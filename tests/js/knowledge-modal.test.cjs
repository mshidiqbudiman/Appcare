const test = require("node:test");
const assert = require("node:assert/strict");
const fs = require("node:fs");
const os = require("node:os");
const path = require("node:path");
const { execFile } = require("node:child_process");
const { promisify } = require("node:util");

const run = promisify(execFile);
const root = path.resolve(__dirname, "../..");
const chrome =
    process.env.CHROME_PATH ||
    "C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe";

test(
    "Add Known Issue modal scrolls within short and mobile viewports",
    { timeout: 120000 },
    async (context) => {
        if (!fs.existsSync(chrome)) {
            context.skip("Set CHROME_PATH to run the browser test.");
            return;
        }
        const { createServer } = await import("vite");
        const server = await createServer({
            root,
            configFile: path.join(root, "vite.config.js"),
            server: { host: "127.0.0.1", port: 0 },
        });
        try {
            await server.listen();
            const port = server.httpServer.address().port;
            for (const [width, height] of [
                [1366, 600],
                [1366, 768],
                [390, 600],
            ]) {
                const profile = fs.mkdtempSync(
                    path.join(os.tmpdir(), "appcare-knowledge-modal-"),
                );
                try {
                    const { stdout, stderr } = await run(
                        chrome,
                        [
                            "--headless=new",
                            "--disable-gpu",
                            "--no-sandbox",
                            `--user-data-dir=${profile}`,
                            `--window-size=${width},${height}`,
                            "--virtual-time-budget=5000",
                            "--dump-dom",
                            `http://127.0.0.1:${port}/tests/browser/knowledge-modal.html`,
                        ],
                        {
                            timeout: 30000,
                            maxBuffer: 2 * 1024 * 1024,
                            windowsHide: true,
                        },
                    );
                    const result = stdout.match(
                        /<pre id="result">(PASS|FAIL) (\{[^<]+\})<\/pre>/,
                    );
                    assert.ok(result, stderr || stdout.slice(-1000));
                    assert.equal(
                        result[1],
                        "PASS",
                        `${width}x${height}: ${result[2]}`,
                    );
                } finally {
                    const tempRoot = fs.realpathSync(os.tmpdir());
                    const resolvedProfile = fs.realpathSync(profile);
                    if (resolvedProfile.startsWith(tempRoot + path.sep)) {
                        try {
                            fs.rmSync(resolvedProfile, {
                                recursive: true,
                                force: true,
                            });
                        } catch {
                            /* Chrome may still be closing. */
                        }
                    }
                }
            }
        } finally {
            await server.close();
        }
    },
);
