const test = require("node:test");
const assert = require("node:assert/strict");
const fs = require("node:fs");
const os = require("node:os");
const path = require("node:path");
const { execFile } = require("node:child_process");
const { promisify } = require("node:util");

const run = promisify(execFile);
const projectRoot = path.resolve(__dirname, "../..");
const chrome =
    process.env.CHROME_PATH ||
    "C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe";

test(
    "Priority select works on the first interaction in the Tickets component",
    { timeout: 60000 },
    async (context) => {
        if (!fs.existsSync(chrome)) {
            context.skip(
                "Set CHROME_PATH to run the browser interaction test.",
            );
            return;
        }

        const { createServer } = await import("vite");
        const server = await createServer({
            root: projectRoot,
            configFile: path.join(projectRoot, "vite.config.js"),
            server: { host: "127.0.0.1", port: 0 },
        });
        const profile = fs.mkdtempSync(
            path.join(os.tmpdir(), "appcare-priority-"),
        );
        try {
            await server.listen();
            const port = server.httpServer.address().port;
            const { stdout, stderr } = await run(
                chrome,
                [
                    "--headless=new",
                    "--disable-gpu",
                    "--no-sandbox",
                    `--user-data-dir=${profile}`,
                    "--virtual-time-budget=5000",
                    "--dump-dom",
                    `http://127.0.0.1:${port}/tests/browser/tickets-priority.html`,
                ],
                {
                    timeout: 30000,
                    maxBuffer: 2 * 1024 * 1024,
                    windowsHide: true,
                },
            );
            assert.match(
                stdout,
                /<pre id="result">PASS \{"initial":""/,
                stderr,
            );
            assert.match(stdout, /"placeholder":"Select priority"/);
            assert.match(stdout, /"required":true/);
            assert.match(stdout, /"low":"low"/);
            assert.match(stdout, /"high":"high"/);
            assert.match(stdout, /"reopenedAfterClose":""/);
            assert.match(stdout, /"submitted":"high"/);
            assert.match(stdout, /"reopenedAfterSubmit":""/);
        } finally {
            await server.close();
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
    },
);
