const test = require("node:test");
const assert = require("node:assert/strict");
const fs = require("node:fs");
const path = require("node:path");
const { parse: parseVue } = require("@vue/compiler-sfc");
const { parse: parseJavaScript } = require("@babel/parser");

const component = parseVue(
    fs.readFileSync(
        path.resolve(__dirname, "../../resources/js/pages/Tickets.vue"),
        "utf8",
    ),
).descriptor;
const script = component.scriptSetup.content;
const loadNode = parseJavaScript(script, {
    sourceType: "module",
}).program.body.find(
    (node) => node.type === "FunctionDeclaration" && node.id.name === "load",
);
assert.ok(loadNode);

test("latest ticket request wins when an earlier response arrives late", async () => {
    const requests = [];
    const api = {
        get(url, options) {
            return new Promise((resolve) =>
                requests.push({ url, options, resolve }),
            );
        },
    };
    const page = { value: 2 };
    const sort = { value: "newest" };
    const perPage = { value: 15 };
    const filters = { search: "", status: "", priority: "", category_id: "" };
    const tickets = { value: null };
    const loading = { value: false };
    const listError = { value: "" };
    const load = new Function(
        "api",
        "page",
        "sort",
        "perPage",
        "filters",
        "tickets",
        "loading",
        "listError",
        "errorMessage",
        `let requestId = 0; ${script.slice(loadNode.start, loadNode.end)}; return load;`,
    )(
        api,
        page,
        sort,
        perPage,
        filters,
        tickets,
        loading,
        listError,
        (error) => error.message,
    );

    const oldRequest = load();
    page.value = 1;
    sort.value = "oldest";
    perPage.value = 10;
    filters.search = "VPN";
    const newRequest = load();

    assert.equal(requests.length, 2);
    assert.deepEqual(requests[1].options.params, {
        page: 1,
        sort: "oldest",
        per_page: 10,
        search: "VPN",
    });
    requests[1].resolve({ data: { data: { data: [{ id: 2 }], total: 1 } } });
    await newRequest;
    requests[0].resolve({ data: { data: { data: [{ id: 1 }], total: 1 } } });
    await oldRequest;

    assert.deepEqual(tickets.value.data, [{ id: 2 }]);
    assert.equal(loading.value, false);
});
