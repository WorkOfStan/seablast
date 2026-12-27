"use strict";
/**
 * ButtonPanel component
 *
 * Usage:
 *     const buttonPanel = new ButtonPanel();
 *     // ... add other buttons ...
 *     // Finally, add the cancel button which will always be last
 *     buttonPanel.addCancelButton(overlayDiv);
 *     // ... append buttonPanel.element to the DOM ...
 * Create the panel after the DOM is ready.
 *
 * TODO: if there's just one button, show it automatically instead of the "☰" button
 *
 * @class
 * @constructor
 * @public
 * @param {string} additionalClasses separated by a space
 */
export class ButtonPanel {
  constructor(additionalClasses = "") {
    this.element = document.createElement("div");
    this.element.className =
      "buttonPanel" + (additionalClasses ? " " + additionalClasses : "");
    // Toggle menu
    this.addButton("☰", "responsive button--toggle", function () {
      // setTimeout seems to be ignored by Android Chrome
      setTimeout(() => {
        // 'this' refers to the 'this' value from the surrounding scope
        // Code to execute after 700ms so that user doesn't click the button appearing below
        this.closest(".buttonPanel").classList.toggle("dont-hide");
      }, 700);
    });
  }

  /**
   *
   * @param {string} text
   * @param {string} classes
   * @param {?function} onClick
   * @param {?string} hotkey
   */
  addButton(text, classes = "", onClick = null, hotkey = null) {
    const button = document.createElement("button");
    button.type = "button";
    button.textContent = text;
    button.className = classes;
    if (hotkey !== null) button.dataset.hotkey = hotkey;
    // Applications can replace the default delayed toggle without removing other listeners.
    if (typeof onClick === "function") button.onclick = onClick;
    this.element.append(button);
  }

  /**
   * Remove element relevant for the ButtonPanel instance
   * @param {HTMLElement} overlayDiv
   */
  addCancelButton(overlayDiv) {
    this.addButton(
      "✖ Zrušit",
      "responsive button--cancel",
      () => overlayDiv.remove(),
      "Escape",
    );
  }
}
