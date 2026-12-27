const assert = require("node:assert/strict");
const fs = require("node:fs");
const path = require("node:path");
const vm = require("node:vm");

function element(tag) {
  return {
    nodeType: 1,
    tag,
    dataset: {},
    style: {},
    children: [],
    classList: { contains: () => false },
    append(...nodes) {
      this.children.push(...nodes);
    },
    replaceChildren() {
      this.children = [];
    },
    remove() {
      this.removed = true;
    },
    focus() {},
    addEventListener(event, handler) {
      this[event] = handler;
    },
    querySelector(selector) {
      return this.children.find((child) => child.id === selector.split("#")[1]);
    },
    set innerHTML(value) {
      assert.fail("Unexpected HTML sink: " + value);
    },
  };
}

async function main() {
  const calls = [];
  const warnings = [];
  let ok = false;
  const context = vm.createContext({
    document: { body: element("body"), createElement: element },
    console: { log() {}, error() {} },
    async fetch(url, options) {
      calls.push({ url, options });
      return { ok, status: ok ? 200 : 400, json: async () => ({}) };
    },
  });
  for (const file of ["button-panel.js", "overlay.js"]) {
    const source = fs.readFileSync(
      path.join(__dirname, "../assets/scripts", file),
      "utf8",
    );
    vm.runInContext(
      source.replace(/^import .*;$/gm, "").replace("export class", "class"),
      context,
    );
  }
  const Overlay = vm.runInContext("Overlay", context);
  const overlay = new Overlay(
    { API_BASE: "/books", flags: [], csrfToken: "token" },
    { addBanner: (message, type) => warnings.push(type) },
  );
  const cell = element("td");
  cell.dataset = { api: "api/sb/poseidon/?id=7", apiParameter: "val" };
  cell.textContent = "original";
  overlay.create([cell]); // Legacy application collection.
  const root = overlay.overlayDiv;
  const [editor, counter, panel] = root.children;
  assert.equal(editor.value, "original");
  assert.equal(panel.children[1].dataset.hotkey, "Escape");
  assert.equal(panel.children[2].dataset.hotkey, "Ctrl+Enter");
  editor.value = "<img>\ntext";
  editor.input();
  assert.equal(counter.children[2].textContent, 2);
  await panel.children[2].onclick();
  assert.deepEqual(warnings, ["warning"]);
  assert.equal(root.removed, undefined);
  assert.equal(cell.textContent, "original");
  ok = true;
  await overlay.save();
  assert.equal(calls[1].url, "/books/api/sb/poseidon/?id=7");
  assert.equal(calls[1].options.method, "POST");
  assert.deepEqual(JSON.parse(calls[1].options.body), {
    val: editor.value,
    csrfToken: "token",
  });
  assert.equal(root.removed, true);
  assert.equal(cell.children[0], "<img>");
  assert.equal(cell.children[1].tag, "br");
  assert.equal(cell.children.slice(2).join(""), "\ntext");

  overlay.create(cell);
  await overlay.save();
  assert.equal(calls.length, 2);
  overlay.create(cell);
  overlay.overlayDiv.children[2].children[1].onclick();
  assert.equal(overlay.overlayDiv.removed, true);
  assert.equal(calls.length, 2);
}

main().catch((error) => {
  console.error(error);
  process.exitCode = 1;
});
