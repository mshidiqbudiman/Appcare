const test = require("node:test");
const assert = require("node:assert/strict");
const fs = require("node:fs");
const path = require("node:path");
const { parse: parseVue } = require("@vue/compiler-sfc");
const { parse: parseJavaScript } = require("@babel/parser");

const component = parseVue(
    fs.readFileSync(
        path.resolve(__dirname, "../../resources/js/pages/Knowledge.vue"),
        "utf8",
    ),
).descriptor;
const script = component.scriptSetup.content;
const functions = parseJavaScript(script, { sourceType: "module" }).program.body
    .filter((node) => node.type === "FunctionDeclaration")
    .map((node) => [node.id.name, script.slice(node.start, node.end)]);
const source = new Map(functions);

test("delete confirmation uses the selected article and cancel makes no request", () => {
    const articleToDelete = { value: null };
    const deleteError = { value: "Old error" };
    const deletingArticle = { value: false };
    const actions = new Function(
        "articleToDelete",
        "deleteError",
        "deletingArticle",
        `${source.get("confirmDelete")}; ${source.get("closeDeleteConfirmation")}; return { confirmDelete, closeDeleteConfirmation };`,
    )(articleToDelete, deleteError, deletingArticle);

    const article = { id: 4, title: "VPN connection drops" };
    actions.confirmDelete(article);
    assert.equal(articleToDelete.value, article);
    assert.equal(deleteError.value, "");
    assert.match(component.template.content, /Hapus artikel “\{\{ articleToDelete\.title \}\}”\?/);

    deletingArticle.value = true;
    actions.closeDeleteConfirmation();
    assert.equal(articleToDelete.value, article);
    deletingArticle.value = false;
    actions.closeDeleteConfirmation();
    assert.equal(articleToDelete.value, null);
});
