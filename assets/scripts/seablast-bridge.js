"use strict";
// seablast-bridge.js is ES module and so are the scripts from which is imported below

// Note: update ?v= for the imported JavaScripts when changed
import { BannerManager, ErrorLogger, getCsrfToken } from "./seablast.js?v=2";
import { ButtonPanel } from "./button-panel.js?v=2";
import { Overlay } from "./overlay.js?v=2";

// Let's make these accessible for non-module scripts
window.BannerManager = BannerManager;
window.ButtonPanel = ButtonPanel;
window.ErrorLogger = ErrorLogger;
window.getCsrfToken = getCsrfToken;
window.Overlay = Overlay;

//  const errorLogger = new ErrorLogger(env.csrfToken, env.API_BASE);
//  const bannerManager = new BannerManager();
//  const fileInput = document.getElementById("fileInput"); // dropzone
//  const dropZone = document.getElementById("drop_zone"); // dropzone
//  const overlay = new Overlay(env, bannerManager);

// Bind only the bundled navigation, leaving application overrides alone.
const toggle = document.querySelector("[data-sb-menu]");
toggle?.addEventListener("click", () => {
  const expanded = toggle.getAttribute("aria-expanded") === "true";
  toggle.setAttribute("aria-expanded", String(!expanded));
});
