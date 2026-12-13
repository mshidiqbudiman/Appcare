const { readFileSync } = require('node:fs');
const { runInNewContext } = require('node:vm');
const assert = require('node:assert/strict');
const { test } = require('node:test');

function component() {
  const source = readFileSync('resources/js/pages/VerifyOtp.vue', 'utf8')
    .match(/<script setup>([\s\S]*?)<\/script>/)[1]
    .replace(/^import .*;\r?\n/gm, '');
  const requests = [];
  const context = {
    ref: (value) => ({ value }),
    computed: (getter) => ({ get value() { return getter(); } }),
    onMounted() {}, onUnmounted() {},
    useRouter: () => ({ push: async () => {} }),
    api: { post: (...args) => {
      requests.push(args);
      return new Promise(() => {});
    } },
    Date, Math, String, Array, setTimeout, clearInterval,
  };
  runInNewContext(source + '\nthis.handlers = { input, code, busy, pasteCode, updateCode, verify };', context);
  const { input, code, busy, pasteCode, updateCode, verify } = context.handlers;
  input.value = {
    value: '', selectionStart: 0,
    focus() {}, setSelectionRange(start) { this.selectionStart = start; },
  };
  return { input, code, busy, pasteCode, updateCode, verify, requests };
}

function paste(app, text) {
  let prevented = false;
  app.pasteCode({ clipboardData: { getData: () => text }, preventDefault() { prevented = true; } });
  assert.equal(prevented, true);
}

test('complete paste trims surrounding whitespace and verifies once', () => {
  const app = component();
  paste(app, ' 012345 \n');
  assert.equal(app.code.value, '012345');
  assert.equal(app.busy.value, true);
  assert.equal(app.requests.length, 1);
  assert.equal(app.requests[0][1].code, '012345');
  app.updateCode({ target: app.input.value });
  paste(app, '012345');
  assert.equal(app.requests.length, 1);
});

test('invalid paste leaves the current code and sends no request', () => {
  for (const text of ['12345', '1234567', '12a456', '12 456', '１２３４５６']) {
    const app = component();
    app.code.value = '123';
    app.input.value.value = '123';
    paste(app, text);
    assert.equal(app.code.value, '123');
    assert.equal(app.requests.length, 0);
  }
});

test('typing the sixth digit waits for manual verification', () => {
  const app = component();
  app.input.value.value = '012345';
  app.input.value.selectionStart = 6;
  app.updateCode({ target: app.input.value });
  assert.equal(app.requests.length, 0);
  app.verify();
  assert.equal(app.requests.length, 1);
});
