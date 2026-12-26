"use strict";
/* global csrfToken */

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
        mode: "same-origin",
        redirect: "error",
        body,
      });
      if (response.status === 413) {
        status.textContent = "The file exceeds the upload size limit.";
        return;
      }
      const result = await response.json();
      if (!response.ok) {
        status.textContent =
          typeof result?.message === "string" && result.message
            ? result.message
            : "Upload failed. Check the file and try again.";
        return;
      }
      if (response.status !== 200 || typeof result?.value !== "string") {
        throw new Error("Missing saved value");
      }
      value.textContent = result.value;
      cell.dataset.expected = JSON.stringify(result.value);
      status.textContent = "Saved.";
    } catch {
      // A lost response can follow a successful commit. Never replay it automatically.
      status.textContent =
        "Upload could not be confirmed. Refresh the table before retrying.";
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
