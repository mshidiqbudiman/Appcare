const test = require("node:test");
const assert = require("node:assert/strict");
const fs = require("node:fs");
const path = require("node:path");
const { parse: parseVue } = require("@vue/compiler-sfc");
const { parse: parseJavaScript } = require("@babel/parser");

const componentPath = path.resolve(
    __dirname,
    "../../resources/js/pages/Knowledge.vue",
);
const component = fs.readFileSync(componentPath, "utf8");
const script = parseVue(component).descriptor.scriptSetup.content;
const declaration = parseJavaScript(script, {
    sourceType: "module",
}).program.body.find(
    (node) =>
        node.type === "FunctionDeclaration" && node.id.name === "copySolution",
);
assert.ok(declaration, "Knowledge.vue defines copySolution");
const functionSource = script.slice(declaration.start, declaration.end);

function createCopyAction(writeText) {
    const copyFeedback = { value: null };
    const navigator = { clipboard: { writeText } };
    const copySolution = new Function(
        "navigator",
        "copyFeedback",
        `${functionSource}; return copySolution;`,
    )(navigator, copyFeedback);
    return { copySolution, copyFeedback };
}

test("copies the stored solution rather than the problem", async () => {
    const copied = [];
    const { copySolution, copyFeedback } = createCopyAction(async (text) => {
        copied.push(text);
    });

    await copySolution({
        id: 12,
        problem: "Do not copy this problem",
        checks: "Do not copy these checks",
        solution: "Restart the service",
    });

    assert.deepEqual(copied, ["Restart the service"]);
    assert.deepEqual(copyFeedback.value, {
        articleId: 12,
        message: "Solusi berhasil disalin.",
        success: true,
    });
});

test("reports clipboard failure", async () => {
    const { copySolution, copyFeedback } = createCopyAction(async () => {
        throw new Error("Clipboard unavailable");
    });

    await copySolution({ id: 7, solution: "Actual solution" });

    assert.deepEqual(copyFeedback.value, {
        articleId: 7,
        message: "Gagal menyalin solusi.",
        success: false,
    });
});
