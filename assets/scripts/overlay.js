"use strict";
// TODO inject button-panel instead of importing it
import { ButtonPanel } from "./button-panel.js?v=2";

export class Overlay {
  /**
   * @param {import('Environment.js').Environment} env
   * @param {BannerManager} bannerManager
   */
  constructor(env, bannerManager) {
    this.env = env;
    this.bannerManager = bannerManager;

    /** @type {string} apiUrl */
    this.apiUrl = "";
    /** @type {string} apiParamName */
    this.apiParamName = "";
    /** @type {string} currentText */
    this.currentText = ""; // Store the original text. It's only assigned once in create().
    /** @type {?HTMLElement} editedElement */
    this.editedElement = null;
    /** @type {"text"|"color"} */
    this.editorType = "text";
    /** @type {string} */
    this.editorSelector = "textarea#overlayTextarea";
    /** @type {?HTMLElement} overlayDiv */
    this.overlayDiv = null;
  }

  /** Apply validated colors through DOM properties, without inline style attributes in HTML. */
  applyColorFields(root = document) {
    root.querySelectorAll("[data-admin-color]").forEach((element) => {
      const color = this.normalizeHexColor(
        element.getAttribute("data-admin-color"),
      );
      if (color !== null) {
        element.style.backgroundColor = color;
      }
    });
  }

  /**
   * Accept an existing single-element collection during application migration.
   * @param {HTMLElement|ArrayLike<HTMLElement>} element
   */
  create(element) {
    if (!element.nodeType) element = element[0];
    if (!element) return;
    this.editedElement = element;

    // Note: api URL expected to work in the app root directory
    this.apiUrl = `${this.env.API_BASE}/${element.dataset.api}`;
    this.apiParamName = element.dataset.apiParameter;

    // Store the original text. It's only assigned here.
    this.currentText = element.textContent;
    //console.log("currentText", this.currentText); // debug
    // Detect editor type
    this.editorType = element.classList.contains("color-edit")
      ? "color"
      : "text";
    this.editorSelector =
      this.editorType === "color"
        ? "input#overlayColorInput"
        : "textarea#overlayTextarea";

    // Prepare initial value
    let initialValue = this.currentText;
    if (this.editorType === "color") {
      initialValue = this.normalizeHexColor(this.currentText) ?? "#000000";
    }

    const overlayDiv = document.createElement("div");
    overlayDiv.id = "overlay";
    this.overlayDiv = overlayDiv;
    overlayDiv.addEventListener("click", (event) => {
      // Only save when clicking outside the editor and its controls.
      if (event.target === overlayDiv) this.save();
    });

    // Create editor (textarea or color input)
    const editorEl = document.createElement(
      this.editorType === "color" ? "input" : "textarea",
    );
    if (this.editorType === "color") editorEl.type = "color";
    editorEl.id =
      this.editorType === "color" ? "overlayColorInput" : "overlayTextarea";
    editorEl.value = initialValue;

    // Create the button panel
    const buttonPanel = new ButtonPanel();
    buttonPanel.addCancelButton(overlayDiv);

    if (this.editorType === "text") {
      // Create counter div BELOW the textarea
      // TODO make it optional, e.g. if there's a data-counter="znaků slov"
      const counterDiv = document.createElement("div");
      counterDiv.className = "text-counter";
      const chars = document.createElement("span");
      chars.id = "charCount";
      const words = document.createElement("span");
      words.id = "wordCount";
      counterDiv.append(chars, " znaků | ", words, " slov");

      buttonPanel.addButton(
        "Uložit text",
        "responsive button--save",
        () => this.save(),
        "Ctrl+Enter",
      );

      if (this.env.flags.includes("ui_allowAI")) {
        buttonPanel.addButton("AI návrh textu", "responsive", () => {
          if (editorEl.value) {
            this.sendTextToAI(editorEl.value)
              .then((aiResponse) => {
                // quick solution. TODO: visually appealing
                editorEl.value =
                  (confirm(
                    "Nahradit tímto textem (nebo jen přidat)? " + aiResponse,
                  )
                    ? ""
                    : editorEl.value + " - ") + aiResponse;
                updateCounter();
              })
              .catch((error) => {
                console.error("An error occurred:", error);
                this.bannerManager.addBanner(
                  "Chyba při zpracování textu.",
                  "warning",
                );
              });
          } else {
            console.error("No area to process");
          }
        });
      }

      // Append elements **in the correct order**: textarea -> counter -> buttons
      overlayDiv.append(editorEl, counterDiv, buttonPanel.element);
      document.body.append(overlayDiv);
      editorEl.focus();

      // **Function to update counter**
      const updateCounter = () => {
        const text = editorEl.value;
        const charCount = text.length;
        const wordCount = text.trim() ? text.trim().split(/\s+/).length : 0;
        chars.textContent = charCount;
        words.textContent = wordCount;
      };

      // **Bind event to textarea input**
      editorEl.addEventListener("input", updateCounter);
      updateCounter(); // Update counter on load
    } else {
      // COLOR editor
      // Note: multiple Escapes are needed to leave the color edit. An Escape handler could be added.
      buttonPanel.addButton("Uložit", "responsive button--save", () =>
        this.save(),
      );
      overlayDiv.append(editorEl, buttonPanel.element);
      document.body.append(overlayDiv);
      // Prevent clicks on the input from propagating to the overlay.
      for (const event of ["click", "mousedown", "pointerdown"]) {
        editorEl.addEventListener(event, (e) => e.stopPropagation());
      }
      editorEl.focus();
      // Open the picker immediately where supported.
      const input = editorEl;
      try {
        if (typeof input.showPicker === "function") {
          input.showPicker(); // Chromium-based browsers (newer versions)
        } else {
          input.click(); // Fallback (works in some browsers)
        }
      } catch (e) {
        // Some browsers block this – user must click manually
      }

      // Recommended UX: save immediately after the color changes
      editorEl.addEventListener("change", () => this.save());
    }
  }

  /**
   * Escape text for safe HTML insertion.
   *
   * @param {string} value
   * @returns {string}
   */
  static escapeHtml(value) {
    return String(value)
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/\"/g, "&quot;")
      .replace(/'/g, "&#39;");
  }

  /**
   * Send new value to a server API
   * @returns {Promise<void>}
   */
  async save() {
    const { overlayDiv, editedElement, editorType } = this;
    const rawNewValue = overlayDiv.querySelector(this.editorSelector).value;

    // Don't save if the val was not actually changed to save bandwidth
    // Normalize compare for color
    let compareNew = rawNewValue;
    let compareOld = this.currentText;

    if (this.editorType === "color") {
      compareNew = (
        this.normalizeHexColor(rawNewValue) ?? rawNewValue
      ).toLowerCase();
      compareOld = (
        this.normalizeHexColor(this.currentText) ?? this.currentText
      ).toLowerCase();
    }

    if (compareNew === compareOld) {
      console.log("No changes detected, skipping save.");
      this.overlayDiv?.remove();
      return;
    }

    const postData = {
      [this.apiParamName]: rawNewValue,
      csrfToken: this.env.csrfToken,
    };

    try {
      const response = await fetch(this.apiUrl, {
        method: "POST",
        mode: "same-origin",
        redirect: "error",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify(postData),
      });
      if (!response.ok) {
        throw new Error(response.statusText || String(response.status));
      }
      if (response.status !== 204) await response.json();
    } catch (error) {
      console.error("Error sending data:", error);
      this.bannerManager.addBanner(
        "Could not save. Please try again. Error sending data: " + error,
        "warning",
      );
      return;
    }

    if (editorType === "color") {
      const normalized = this.normalizeHexColor(rawNewValue);
      editedElement.textContent = normalized ?? rawNewValue;
      // Show only validated colors immediately.
      if (normalized) editedElement.style.backgroundColor = normalized;
    } else {
      // Preserve line breaks in both the rendered tile and its next edit.
      editedElement.replaceChildren();
      rawNewValue.split("\n").forEach((line, index) => {
        if (index) editedElement.append(document.createElement("br"), "\n");
        editedElement.append(line);
      });
    }
    overlayDiv.remove();

    // Only measure text overflow. TODO: shorter text can still leave extra tiles.
    // Measure in place so table cells keep their layout and collapsed borders.
    // TODO: Is a reload needed for Poseidon as well as overflowing tiles?
    if (
      editorType === "text" &&
      editedElement.scrollHeight > editedElement.clientHeight
    ) {
      location.reload();
    }
  }

  /**
   * @param {string} v
   * @returns {string|null} "#rrggbb" or null
   */
  normalizeHexColor(v) {
    if (typeof v !== "string") return null;
    const s = v.toLowerCase();

    // "#abc" -> "#aabbcc" is intentionally unsupported by the strict color policy.
    // "#aabbcc"
    const m6 = s.match(/^#[0-9a-f]{6}$/);
    if (m6 && s.length === 7) return s;

    return null;
  }

  /**
   * todo - this pt function shouldn't be part of universal
   *
   * @param {string} text
   * @returns
   */
  async sendTextToAI(text) {
    console.log("You entered: " + text);

    const dataToSend = {
      csrfToken: this.env.csrfToken,
      userInput: text,
    };

    // Return the fetch promise directly
    const response = await fetch(this.env.API_BASE_DIR + "text", {
      method: "POST",
      headers: {
        "Content-Type": "application/json",
      },
      body: JSON.stringify(dataToSend),
    });

    if (!response.ok) {
      // If the response is not 2xx, throw an error
      throw new Error("Network response was not ok");
    }

    const result = await response.json();
    console.log("User input: " + text);

    // Catch the error outside to differentiate ok vs error response
    return result.eloquentResponse;
  }
}
