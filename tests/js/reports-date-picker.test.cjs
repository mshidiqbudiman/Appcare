const test = require("node:test");
const assert = require("node:assert/strict");
const fs = require("node:fs");
const path = require("node:path");
const { parse: parseVue } = require("@vue/compiler-sfc");
const { parse: parseJavaScript } = require("@babel/parser");

const component = parseVue(
    fs.readFileSync(
        path.resolve(__dirname, "../../resources/js/pages/Reports.vue"),
        "utf8",
    ),
).descriptor;
const script = component.scriptSetup.content;
const declaration = parseJavaScript(script, {
    sourceType: "module",
}).program.body.find(
    (node) =>
        node.type === "FunctionDeclaration" &&
        node.id.name === "openDatePicker",
);
assert.ok(declaration);
const openDatePicker = new Function(
    `${script.slice(declaration.start, declaration.end)}; return openDatePicker;`,
)();

test("both date inputs call the picker on input clicks", () => {
    const template = component.template.content;
    assert.match(
        template,
        /v-model="filter\.from"[^>]*@click="openDatePicker"/s,
    );
    assert.match(template, /v-model="filter\.to"[^>]*@click="openDatePicker"/s);

    for (const clickedArea of [
        "date digits",
        "empty input area",
        "calendar icon",
    ]) {
        let calls = 0;
        const input = {
            value: "2026-12-13",
            showPicker() {
                calls++;
            },
        };
        openDatePicker({ currentTarget: input, clickedArea });
        assert.equal(calls, 1);
        assert.equal(input.value, "2026-12-13");
    }
});

test("unsupported or blocked picker leaves the native input usable", () => {
    assert.doesNotThrow(() => openDatePicker({ currentTarget: { value: "" } }));
    assert.doesNotThrow(() =>
        openDatePicker({
            currentTarget: {
                showPicker() {
                    throw new Error("Picker blocked");
                },
            },
        }),
    );
});
