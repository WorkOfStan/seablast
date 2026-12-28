"use strict";
/* global csrfToken, API_BASE, ErrorLogger */

const uploadLogger = new ErrorLogger(csrfToken, API_BASE);

function uploadSize(bytes) {
  return bytes < 1048576
    ? bytes + " bytes"
    : (bytes / 1048576).toFixed(2) + " MiB";
}

function uploadBodyKind(text) {
  if (!text.trim()) return "empty";
  const prefix = text.slice(0, 512);
  if (/(?:warning|fatal error|notice)(?:<\/b>)?:/i.test(prefix))
    return "php_warning";
  return /^\s*</.test(prefix) ? "markup" : "other";
}

function reportUpload(event, details, error) {
  const name = error?.name;
  const type = [
    "TypeError",
    "SyntaxError",
    "AbortError",
    "NetworkError",
    "Error",
  ].includes(name)
    ? name
    : "unknown";
  const message = event + " " + JSON.stringify({ ...details, type });
  console.error(message);
  // Exclude the admin query string, which can contain private filter values.
  void uploadLogger.sendErrorData({
    csrfToken,
    page: window.location.pathname,
    severity:
      event === "upload_http_error" && details.status < 500
        ? "warning"
        : "error",
    message,
  });
}

for (const cell of document.querySelectorAll("td[data-upload-api]")) {
  const picker = cell.querySelector('input[type="file"]');
  const progress = cell.querySelector("progress");
  const status = cell.querySelector('[role="status"]');
  const value = cell.querySelector(".admin-upload-value");

  async function upload(files) {
    if (picker.disabled) return;
    if (files.length !== 1) {
      status.textContent = "Choose one file at a time.";
      return;
    }
    if (!csrfToken) {
      status.textContent = "Refresh the page to renew your session.";
      return;
    }

    const file = files[0];
    const limit = Number(picker.dataset.maxBytes);
    if (Number.isSafeInteger(limit) && limit >= 0 && file.size > limit) {
      status.textContent =
        "File too large (" +
        uploadSize(file.size) +
        "). Maximum allowed size: " +
        uploadSize(limit) +
        ".";
      picker.value = "";
      return;
    }

    const started = Date.now();
    const reference = Array.from(
      crypto.getRandomValues(new Uint8Array(16)),
      (byte) => byte.toString(16).padStart(2, "0"),
    ).join("");
    const params = new URL(cell.dataset.uploadApi, window.location.href)
      .searchParams;
    const identifier = (key) => {
      const value = params.get(key);
      return value && /^[a-zA-Z0-9_]{1,64}$/.test(value) ? value : "-";
    };
    const row = params.get("id");
    const details = {
      upload: reference,
      table: identifier("t"),
      field: identifier("key"),
      row: row && /^-?\d{1,20}$/.test(row) ? row : "-",
      bytes: file.size,
    };
    let event = "upload_network_error";
    let rejection;
    picker.disabled = true;
    progress.hidden = false;
    status.textContent = "Uploading and processing…";
    try {
      const body = new FormData();
      body.append("csrfToken", csrfToken);
      body.append("file", files[0]);
      // Preserve the distinction between an empty string and SQL NULL.
      body.append("expected", cell.dataset.expected);
      const response = await fetch(cell.dataset.uploadApi, {
        method: "POST",
        headers: { "X-Upload-Id": reference },
        mode: "same-origin",
        redirect: "error",
        body,
      });
      details.status = response.status;
      const mime = response.headers
        .get("content-type")
        ?.split(";")[0]
        .trim()
        .toLowerCase();
      details.mime = ["application/json", "text/html", "text/plain"].includes(
        mime,
      )
        ? mime
        : "other";
      const length = response.headers.get("content-length");
      details.contentLength =
        length && /^\d{1,16}$/.test(length) ? Number(length) : null;
      event = response.ok ? "upload_body_error" : "upload_http_error";
      const bytes = await response.arrayBuffer();
      details.receivedBytes = bytes.byteLength;
      const text = new TextDecoder().decode(bytes);
      if (response.ok) event = "upload_invalid_json";
      let result;
      try {
        result = JSON.parse(text);
      } catch (error) {
        details.bodyKind = uploadBodyKind(text);
        throw error;
      }
      if (!response.ok) {
        if (typeof result?.message === "string") rejection = result.message;
        throw new Error("Upload rejected");
      }
      event = "upload_invalid_response";
      if (
        response.status !== 200 ||
        typeof result?.value !== "string" ||
        !result.value
      ) {
        throw new Error("Missing saved value");
      }
      event = "upload_ui_error";
      value.textContent = result.value;
      cell.dataset.expected = JSON.stringify(result.value);
      status.textContent = "Saved.";
    } catch (error) {
      // A lost response can follow a successful commit. Never replay it automatically.
      let message =
        "Upload could not be confirmed. Refresh the table before retrying.";
      if (event === "upload_ui_error") {
        message = "File saved. Refresh the table to see the new value.";
      } else if (details.status === 413) {
        message =
          "The file (" +
          uploadSize(file.size) +
          ") exceeds the server upload size limit.";
      } else if (event === "upload_http_error" && rejection) {
        message = rejection;
      }
      status.textContent = message + " Reference: " + reference;
      details.elapsedMs = Date.now() - started;
      reportUpload(event, details, error);
    } finally {
      picker.value = "";
      picker.disabled = false;
      progress.hidden = true;
    }
  }

  picker.addEventListener("change", () => upload(picker.files));
  cell.addEventListener("dragover", (event) => {
    event.preventDefault();
    if (!picker.disabled) cell.classList.add("is-dragover");
  });
  cell.addEventListener("dragleave", (event) => {
    if (!cell.contains(event.relatedTarget))
      cell.classList.remove("is-dragover");
  });
  cell.addEventListener("drop", (event) => {
    event.preventDefault();
    cell.classList.remove("is-dragover");
    return upload(event.dataTransfer.files);
  });
}
