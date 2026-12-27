const assert = require("node:assert/strict");
const fs = require("node:fs");
const path = require("node:path");
const vm = require("node:vm");

const requests = [];
let now = 100000;
let banners = 0;
const context = vm.createContext({
  console: { error() {}, log() {} },
  window: { location: { href: "https://example.test/page" } },
  Date: class extends Date {
    static now() {
      return now;
    }
  },
  fetch(url, options) {
    return new Promise((resolve) => requests.push({ url, options, resolve }));
  },
});
const source = fs
  .readFileSync(path.join(__dirname, "../assets/scripts/seablast.js"), "utf8")
  .replace(/^export\s*\{[^}]*\};?\s*$/gm, "");
vm.runInContext(
  source +
    "\nglobalThis.ErrorLogger = ErrorLogger; globalThis.BannerManager = BannerManager;",
  context,
);
context.BannerManager.prototype.addBanner = () => {
  banners++;
};
async function respond(index, status, retryAfter = null) {
  requests[index].resolve({
    status,
    ok: false,
    headers: {
      get(name) {
        assert.equal(name, "Retry-After");
        return retryAfter;
      },
    },
  });
  await new Promise((resolve) => setImmediate(resolve));
}

async function main() {
  const logger = new context.ErrorLogger("token", "/app");
  const stateless = new context.ErrorLogger(null, "/app");
  stateless.log("local-only diagnostic");
  assert.equal(requests.length, 0);
  logger.log("normal");
  assert.equal(requests.length, 1);
  assert.equal(JSON.parse(requests[0].options.body).csrfToken, "token");
  assert.equal(requests[0].url, "/app/api/sb/error");
  await respond(0, 429, "10");
  logger.log("paused");
  assert.equal(requests.length, 1);
  now += 10000;
  logger.log("resumed");
  assert.equal(requests.length, 2);
  await respond(1, 429, new Date(now + 20000).toUTCString());
  logger.log("date paused");
  assert.equal(requests.length, 2);
  now += 20000;
  logger.log("date resumed");
  assert.equal(requests.length, 3);
  await respond(2, 429);
  now += 59999;
  logger.log("fallback paused");
  assert.equal(requests.length, 3);
  now++;
  logger.log("fallback resumed");
  assert.equal(requests.length, 4);
  await respond(3, 403);
  now += 1000000;
  logger.log("disabled");
  assert.equal(requests.length, 4);
  assert.equal(banners, 0);
  const other = new context.ErrorLogger("token", "/app");
  other.log("other instance");
  assert.equal(requests.length, 5);
  await respond(4, 500);
  assert.equal(banners, 1);
  console.log("ErrorLogger cooldown, disable, and fallback tests passed.");
}

main().catch((error) => {
  console.error(error);
  process.exitCode = 1;
});
