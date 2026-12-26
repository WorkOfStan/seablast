const assert = require("node:assert/strict");
const { File } = require("node:buffer");
const fs = require("node:fs");
const path = require("node:path");
const vm = require("node:vm");

const calls = [];
const events = {};
const listen = (event, handler) => (events[event] = handler);
const picker = { addEventListener: listen };
const progress = { hidden: true };
const status = {};
const value = { textContent: "old.txt" };
for (const node of [value, status]) {
  Object.defineProperty(node, "innerHTML", {
    set() {
      assert.fail("Upload values and errors must be plain text");
    },
  });
}
const selectors = {
  'input[type="file"]': picker,
  progress,
  '[role="status"]': status,
  ".admin-upload-value": value,
};
const cell = {
  addEventListener: listen,
  classList: new Set(),
  contains: (element) => element === picker,
  querySelector: (selector) => selectors[selector],
  dataset: {
    expected: '"old.txt"',
    uploadApi:
      "https://example.test/books/api/sb/table-upload?t=docs&key=file&id=9007199254740993",
  },
};
cell.classList.remove = cell.classList.delete;
let reply;
const context = {
  document: {
    querySelectorAll(selector) {
      assert.equal(selector, "td[data-upload-api]");
      return [cell];
    },
  },
  csrfToken: "test-token",
  FormData,
  fetch(url, options) {
    calls.push({ url, options });
    return reply();
  },
};
vm.runInNewContext(
  fs.readFileSync(
    path.join(__dirname, "../assets/scripts/admin-upload.js"),
    "utf8",
  ),
  context,
);

function drop(...files) {
  let prevented = false;
  const pending = events.drop({
    preventDefault: () => (prevented = true),
    dataTransfer: { files },
  });
  assert.ok(prevented);
  return pending;
}

async function main() {
  const file = new File(["sample"], "client.txt");
  await drop(file, file);
  assert.equal(calls.length, 0);
  events.dragover({ preventDefault() {} });
  assert.ok(cell.classList.has("is-dragover"));
  events.dragleave({ relatedTarget: picker });
  assert.ok(cell.classList.has("is-dragover"));
  events.dragleave({ relatedTarget: null });
  assert.ok(!cell.classList.has("is-dragover"));

  reply = async () => ({
    ok: false,
    status: 422,
    json: async () => ({ message: "<invalid file>" }),
  });
  const pending = drop(file);
  assert.equal(picker.disabled, true);
  assert.equal(progress.hidden, false);
  await drop(file);
  await pending;
  assert.equal(calls.length, 1);
  const { url, options } = calls[0];
  assert.equal(url, cell.dataset.uploadApi);
  assert.equal(options.method, "POST");
  assert.equal(options.mode, "same-origin");
  assert.equal(options.redirect, "error");
  assert.equal(options.body.get("csrfToken"), "test-token");
  assert.equal(options.body.get("file").name, "client.txt");
  assert.equal(options.body.get("expected"), '"old.txt"');
  assert.equal(status.textContent, "<invalid file>");
  assert.equal(value.textContent, "old.txt");
  assert.equal(cell.dataset.expected, '"old.txt"');
  assert.equal(picker.disabled, false);
  assert.equal(progress.hidden, true);

  picker.files = [file];
  reply = async () => ({
    ok: true,
    status: 200,
    json: async () => ({ value: "saved-<1>.txt" }),
  });
  await events.change();
  assert.equal(picker.value, "");
  assert.equal(value.textContent, "saved-<1>.txt");
  assert.equal(cell.dataset.expected, '"saved-<1>.txt"');
  assert.equal(calls.length, 2);

  reply = async () => ({ ok: false, status: 413 });
  await drop(file);
  assert.equal(calls[2].options.body.get("expected"), '"saved-<1>.txt"');
  assert.match(status.textContent, /size limit/);
  reply = async () => {
    throw new Error("private diagnostic");
  };
  await drop(file);
  assert.match(status.textContent, /Refresh/);
  assert.doesNotMatch(status.textContent, /private diagnostic/);
  reply = async () => ({ ok: true, status: 200, json: async () => ({}) });
  await drop(file);
  assert.match(status.textContent, /Refresh/);
  assert.equal(value.textContent, "saved-<1>.txt");
  context.csrfToken = null;
  await drop(file);
  assert.equal(calls.length, 5);
}

main().catch((error) => {
  console.error(error);
  process.exitCode = 1;
});
