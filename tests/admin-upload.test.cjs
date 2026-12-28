const assert = require("node:assert/strict");
const { File } = require("node:buffer");
const fs = require("node:fs");
const path = require("node:path");
const vm = require("node:vm");

const calls = [];
const events = {};
const listen = (event, handler) => (events[event] = handler);
const picker = { dataset: {}, addEventListener: listen };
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
const reports = [];
const context = {
  crypto: require("node:crypto").webcrypto,
  URL,
  TextDecoder,
  API_BASE: "https://example.test/books",
  window: {
    location: {
      pathname: "/poseidon",
      href: "https://example.test/poseidon?secret",
    },
  },
  ErrorLogger: class {
    sendErrorData(data) {
      reports.push(data);
    }
  },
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
    return reply().then((response) => ({
      headers: new Headers({ "content-type": "application/json" }),
      arrayBuffer: async () =>
        new TextEncoder().encode(JSON.stringify(await response.json())),
      ...response,
    }));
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
  picker.dataset.maxBytes = "5";
  await drop(file);
  assert.match(status.textContent, /6 bytes.*5 bytes/);
  picker.files = [file];
  await events.change();
  assert.equal(calls.length, 0);
  picker.dataset.maxBytes = "6";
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
  assert.ok(status.textContent.startsWith("<invalid file> Reference: "));
  assert.match(options.headers["X-Upload-Id"], /^[0-9a-f]{32}$/);
  assert.ok(reports[0].message.includes(options.headers["X-Upload-Id"]));
  assert.ok(reports[0].message.includes("9007199254740993"));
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

  reply = async () => ({
    status: 413,
    ok: false,
    arrayBuffer: async () => Buffer.from("<html>large</html>"),
  });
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
  assert.match(reports[2].message, /^upload_network_error /);
  assert.match(reports[3].message, /^upload_invalid_response /);
  for (const [body, kind] of [
    ["", "empty"],
    ["<html>private</html>", "markup"],
    ["<b>Warning</b>: private", "php_warning"],
    ["private", "other"],
  ]) {
    reply = async () => ({
      ok: true,
      status: 200,
      arrayBuffer: async () => Buffer.from(body),
    });
    await drop(file);
    const record = reports[reports.length - 1];
    assert.match(record.message, /^upload_invalid_json /);
    assert.ok(record.message.includes(kind));
    assert.equal(record.page, "/poseidon");
  }
  reply = async () => ({
    ok: true,
    status: 200,
    arrayBuffer: async () => {
      throw new Error("private");
    },
  });
  await drop(file);
  assert.match(reports[reports.length - 1].message, /^upload_body_error /);
  Object.defineProperty(value, "textContent", {
    set() {
      throw new Error("private");
    },
  });
  reply = async () => ({
    ok: true,
    status: 200,
    json: async () => ({ value: "private" }),
  });
  await drop(file);
  assert.match(status.textContent, /File saved/);
  assert.match(reports[reports.length - 1].message, /^upload_ui_error /);
  for (const report of reports) {
    assert.doesNotMatch(
      report.message,
      /private|client.txt|test-token|secret|old.txt/,
    );
  }
  assert.equal(calls.length, 11);
  context.csrfToken = null;
  await drop(file);
  assert.equal(calls.length, 11);
}

main().catch((error) => {
  console.error(error);
  process.exitCode = 1;
});
