"use strict";
/* global API_BASE, csrfToken */

// Loaded with defer, including on the table selection page.
(() => {
  function bind(selector, event, handler) {
    document.querySelectorAll(selector).forEach((element) => {
      element.addEventListener(event, handler);
    });
  }

  bind(".table-order", "click", function () {
    // Refresh with the clicked sort order and keep all current conditions.
    const pair = this.dataset.order; // Example: "a1", "d2", etc.

    // Parse the current URL to get the query parameters
    const url = new URL(window.location.href);
    const params = new URLSearchParams(url.search);

    // Get the existing "order" parameter, if available
    const order = params.get("order");
    let orderArray = order ? order.split(",") : [];

    // Extract the number from the clicked pair (e.g., "1" from "a1")
    const number = pair.slice(1);

    // Remove any existing entries for this number from the order array
    orderArray = orderArray.filter((entry) => entry.slice(1) !== number);

    // Add the new pair to the start of the array
    orderArray.unshift(pair);

    // Update the "order" parameter
    params.set("order", orderArray.join(","));

    // Refresh the page with the updated query parameters
    window.location.href = url.origin + url.pathname + "?" + params.toString();
  });

  const conditionContainer = document.getElementById("condition-container"); // Container for conditions

  // Function to add a new condition
  function addCondition() {
    const group = document.createElement("div");
    group.className = "condition-group";
    const select = document.createElement("select");
    select.className = "condition-index";
    select.name = "condition-index";
    const placeholder = document.createElement("option");
    placeholder.value = "";
    placeholder.textContent = "-- Select Column --";
    select.appendChild(placeholder);
    const columns = JSON.parse(conditionContainer.dataset.columns);
    Object.entries(columns).forEach(([index, column]) => {
      const option = document.createElement("option");
      option.value = index;
      option.textContent = column;
      select.appendChild(option);
    });
    const input = document.createElement("input");
    input.className = "condition-rule";
    input.name = "condition-rule";
    input.type = "text";
    input.placeholder = "Condition";
    const button = document.createElement("button");
    button.type = "button";
    button.className = "remove-condition";
    button.textContent = "Remove Condition";
    group.append(select, input, button);
    conditionContainer.append(group);
  }

  // Function to remove a condition
  function removeCondition(event) {
    const button = event.target.closest(".remove-condition");
    button?.closest(".condition-group")?.remove();
  }

  // Add a new condition when "Add Condition" is clicked
  document
    .getElementById("add-condition")
    ?.addEventListener("click", addCondition);

  // Remove condition when "Remove" button is clicked
  conditionContainer?.addEventListener("click", removeCondition);

  // Function to collect all conditions and update the URL
  function updateConditionsInURL() {
    const conditions = []; // Array to hold formatted conditions

    // Loop through each condition group
    conditionContainer.querySelectorAll(".condition-group").forEach((group) => {
      const index = group.querySelector(".condition-index").value; // Get selected index
      const rule = group.querySelector(".condition-rule").value; // Get the rule input value

      if (index && rule) {
        conditions.push(index + "|" + rule); // Format as "condition-index|condition-rule"
      }
    });

    // Get the current URL
    const url = new URL(window.location.href);
    const params = new URLSearchParams(url.search);

    // Remove existing `condition[]` parameters
    params.delete("condition[]");

    // Add the new `condition[]` parameters
    conditions.forEach(function (condition) {
      params.append("condition[]", condition);
    });

    // Refresh the page with the updated query parameters
    window.location.href = url.origin + url.pathname + "?" + params.toString();
  }

  // Example: Trigger the update when a button is clicked
  document
    .getElementById("update-conditions")
    ?.addEventListener("click", updateConditionsInURL);

  async function write(url, method, fields) {
    const response = await fetch(url, {
      method,
      mode: "same-origin",
      redirect: "error",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ ...fields, csrfToken }),
    });
    const result = await response.json();
    if (!response.ok) {
      throw new Error(result.message || "Could not update the table.");
    }
  }

  document
    .querySelectorAll(".bool-toggle__input[data-null]")
    .forEach((input) => {
      input.indeterminate = true;
    });
  bind("td[data-api] .bool-toggle__input", "change", async function () {
    const checked = this.checked;
    this.disabled = true;
    try {
      const cell = this.closest("td");
      await write(API_BASE + "/" + cell.dataset.api, "POST", {
        val: checked ? "1" : "0",
      });
      delete this.dataset.null;
    } catch (error) {
      this.checked = !checked;
      this.indeterminate = this.hasAttribute("data-null");
      window.alert(error.message);
    } finally {
      this.disabled = false;
    }
  });

  bind(".add-row-button", "click", async function () {
    const table = this.closest("table");
    const fields = Object.create(null);
    for (const input of table.querySelectorAll(".add-row input[data-column]")) {
      if (input.value !== "") fields[input.dataset.column] = input.value;
    }
    this.disabled = true;
    try {
      await write(table.dataset.rowApi, "POST", fields);
      window.location.reload();
    } catch (error) {
      this.disabled = false;
      window.alert(error.message);
    }
  });

  bind(".delete-row-button", "click", async function () {
    if (!window.confirm("Delete this row?")) return;
    this.disabled = true;
    try {
      await write(this.closest("table").dataset.rowApi, "DELETE", {
        id: this.dataset.id,
      });
      this.closest("tr").remove();
    } catch (error) {
      this.disabled = false;
      window.alert(error.message);
    }
  });
})();
