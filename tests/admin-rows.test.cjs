const assert = require("node:assert/strict");
const fs = require("node:fs");
const path = require("node:path");
const vm = require("node:vm");

const handlers = new Map();
const calls = [];
const alerts = [];
let confirmDelete = false;
let reloads = 0;
let success = false;
const checkbox = {
  checked: false,
  dataset: { null: "" },
  hasAttribute: () => Object.hasOwn(checkbox.dataset, "null"),
  closest: () => ({
    dataset: { api: "api/sb/poseidon/?t=records&key=active&id=1" },
  }),
};
const document = {
  getElementById: () => null,
  querySelectorAll(selector) {
    if (selector === ".bool-toggle__input[data-null]") return [checkbox];
    return [{ addEventListener: (event, fn) => handlers.set(selector, fn) }];
  },
};
const context = {
  document,
  window: {
    alert: (message) => alerts.push(message),
    confirm: () => confirmDelete,
    location: { reload: () => reloads++ },
  },
  API_BASE: "https://example.test/books",
  csrfToken: "test-token",
  URL,
  URLSearchParams,
  async fetch(url, options) {
    calls.push({ url, options, body: JSON.parse(options.body) });
    return {
      ok: success,
      json: async () => ({ message: "Constraint conflict" }),
    };
  },
};
const scripts = path.join(__dirname, "../assets/scripts");
vm.runInNewContext(
  fs.readFileSync(path.join(scripts, "admin.js"), "utf8"),
  context,
);

// The selection page has no filters, buttons or table.
vm.runInNewContext(fs.readFileSync(path.join(scripts, "admin.js"), "utf8"), {
  document: { getElementById: () => null, querySelectorAll: () => [] },
});

async function main() {
  const location = context.window.location;
  location.href =
    "https://example.test/books?t=items&order=a1,d2&condition[]=0%7Ca";
  handlers.get(".table-order").call({ dataset: { order: "d1" } });
  const params = new URL(location.href).searchParams;
  assert.equal(params.get("order"), "d1,d2");
  assert.equal(params.get("t"), "items");
  assert.deepEqual(params.getAll("condition[]"), ["0|a"]);
  assert.equal(checkbox.indeterminate, true);
  const toggle = handlers.get("td[data-api] .bool-toggle__input");
  checkbox.checked = true;
  checkbox.indeterminate = false;
  const pending = toggle.call(checkbox);
  assert.equal(checkbox.disabled, true);
  await pending;
  assert.equal(checkbox.checked, false);
  assert.equal(checkbox.indeterminate, true);
  assert.equal(checkbox.disabled, false);
  success = true;
  checkbox.checked = true;
  checkbox.indeterminate = false;
  await toggle.call(checkbox);
  assert.deepEqual(calls.at(-1).body, { val: "1", csrfToken: "test-token" });
  assert.equal(checkbox.hasAttribute("data-null"), false);
  checkbox.checked = false;
  await toggle.call(checkbox);
  assert.equal(calls.at(-1).body.val, "0");

  const table = {
    dataset: {
      rowApi: "https://example.test/books/api/sb/table-row?t=records",
    },
    querySelectorAll: () => [
      { dataset: { column: "name" }, value: "Sample row" },
      { dataset: { column: "order" }, value: "" },
    ],
  };
  let removed = false;
  const button = {
    closest: (name) =>
      name === "table"
        ? table
        : {
            remove() {
              removed = true;
            },
          },
    dataset: { id: "9007199254740993" },
  };
  await handlers.get(".add-row-button").call(button);
  assert.equal(reloads, 1);
  assert.deepEqual(calls.at(-1).body, {
    name: "Sample row",
    csrfToken: "test-token",
  });
  const remove = handlers.get(".delete-row-button");
  const before = calls.length;
  await remove.call(button);
  assert.equal(calls.length, before);
  confirmDelete = true;
  success = false;
  await remove.call(button);
  assert.equal(removed, false);
  assert.equal(button.disabled, false);
  success = true;
  await remove.call(button);
  const last = calls.at(-1);
  assert.equal(last.url, table.dataset.rowApi);
  assert.equal(last.options.method, "DELETE");
  assert.equal(last.options.mode, "same-origin");
  assert.equal(last.options.redirect, "error");
  assert.equal(last.options.headers["Content-Type"], "application/json");
  assert.deepEqual(last.body, {
    id: "9007199254740993",
    csrfToken: "test-token",
  });
  assert.equal(removed, true);
  assert.deepEqual(alerts, ["Constraint conflict", "Constraint conflict"]);

  let openEditor;
  let editedCell;
  vm.runInNewContext(fs.readFileSync(path.join(scripts, "mit.js"), "utf8"), {
    API_BASE: context.API_BASE,
    csrfToken: context.csrfToken,
    flags: [],
    BannerManager: class {},
    Overlay: class {
      applyColorFields() {}
      create(cell) {
        editedCell = cell;
      }
    },
    document: {
      body: {
        addEventListener(event, handler) {
          assert.equal(event, "click");
          openEditor = handler;
        },
      },
    },
  });
  const cell = { dataset: { api: "api/sb/poseidon" } };
  openEditor({ target: { closest: () => null } });
  assert.equal(editedCell, undefined);
  openEditor({
    target: {
      closest(selector) {
        assert.equal(selector, ".editable[data-api-parameter][data-api]");
        return cell;
      },
    },
  });
  assert.equal(editedCell, cell);
}

main().catch((error) => {
  console.error(error);
  process.exitCode = 1;
});
