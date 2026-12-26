(function (P) {
  "use strict";

  function getCfg() {
    return window.wpsssAdmin || {};
  }

  function confirmHost(target) {
    if (!target) {
      return null;
    }
    if (target.classList && target.classList.contains("tablenav")) {
      return target;
    }
    var nav = closest(target, ".tablenav");
    if (nav) {
      return nav;
    }
    if (closest(target, ".row-actions")) {
      return closest(target, "td") || target.parentNode;
    }
    return target.parentNode;
  }

  function askConfirm(msg, target) {
    if (!msg) {
      return true;
    }
    if (!target || !target.getAttribute) {
      return true;
    }
    var host = confirmHost(target);
    if (target.getAttribute("data-wpsss-armed") === "1") {
      target.removeAttribute("data-wpsss-armed");
      var existing = host && host.querySelector(".wpsss-inline-confirm-hint");
      if (existing) {
        existing.hidden = true;
      }
      return true;
    }
    target.setAttribute("data-wpsss-armed", "1");
    if (typeof window.wenpaiToast === "function") {
      window.wenpaiToast(msg + "（再次点击即可确认）", "warn");
    } else {
      target.setAttribute("title", msg);
      var hint = host && host.querySelector(".wpsss-inline-confirm-hint");
      if (!hint && host) {
        hint = document.createElement("div");
        hint.className = "wpsss-inline-confirm-hint notice notice-warning inline";
        hint.setAttribute("role", "alert");
        host.appendChild(hint);
      }
      if (hint) {
        hint.textContent = msg + "（再次点击确认）";
        hint.hidden = false;
      }
    }
    window.setTimeout(function () {
      if (target && target.getAttribute("data-wpsss-armed") === "1") {
        target.removeAttribute("data-wpsss-armed");
        var stale = host && host.querySelector(".wpsss-inline-confirm-hint");
        if (stale) {
          stale.hidden = true;
        }
      }
    }, 6000);
    return false;
  }

  function closest(el, sel) {
    return el && el.closest ? el.closest(sel) : null;
  }

  function markFocused(el, on) {
    if (!el || !el.classList || !el.matches) {
      return;
    }
    if (el.matches("input, select, textarea, button.btn, a.btn, button.toggle, .choice")) {
      el.classList.toggle("is-focused", on);
    }
  }

  function setToggleText(btn, on) {
    var knob = btn.querySelector("i");
    var onText = btn.getAttribute("data-on") || "已开启";
    var offText = btn.getAttribute("data-off") || "未开启";
    btn.textContent = "";
    if (knob) {
      btn.appendChild(knob);
    } else {
      knob = document.createElement("i");
      btn.appendChild(knob);
    }
    btn.appendChild(document.createTextNode(on ? onText : offText));
    var row = closest(btn, ".simple-row, .wpsss-row");
    if (row) {
      var tile = row.querySelector(".wenpai-row-ico, .wpsss-tile");
      if (tile) {
        tile.classList.toggle("ok", on);
      }
    }
  }

  function syncChoice(input, root) {
    var name = input.getAttribute("name");
    if (!name) {
      return;
    }
    var scope = root || closest(input, ".wenpai-app") || document.querySelector(".wenpai-app");
    if (!scope) {
      return;
    }
    scope.querySelectorAll('.choice input[name="' + name + '"]').forEach(function (radio) {
      var label = closest(radio, ".choice");
      if (label) {
        label.classList.toggle("is-on", radio.checked);
        var tile = label.querySelector(".wpsss-vendor-badge, .vendor-tile");
        if (tile) {
          tile.classList.toggle("accent", radio.checked);
        }
      }
    });
  }

  function postForm(form) {
    if (!form || form.classList.contains("is-busy")) {
      return;
    }
    form.classList.add("is-busy");
    form.querySelectorAll("button").forEach(function (btn) {
      btn.disabled = true;
    });
    HTMLFormElement.prototype.submit.call(form);
  }

  function field(form, key) {
    // Settings form uses wpsss_options[key]; the setup wizard posts flat names.
    return form.querySelector('[name$="[' + key + ']"], [name="' + key + '"]');
  }

  function setSelectValue(select, value) {
    if (!select || value == null || value === "") {
      return;
    }
    var found = false;
    Array.prototype.forEach.call(select.options, function (opt) {
      if (opt.value === value) {
        found = true;
      }
    });
    if (!found) {
      var opt = document.createElement("option");
      opt.value = value;
      opt.textContent = value;
      select.appendChild(opt);
    }
    select.value = value;
  }

  function stashDraft(form) {
    if (!form) {
      return;
    }
    // Kit toggles render a hidden "0" companion plus a "1" checkbox under the
    // same name; only the checkbox carries the real state.
    var boxNames = {};
    form.querySelectorAll('input[type="checkbox"]').forEach(function (el) {
      if (el.name) {
        boxNames[el.name] = true;
      }
    });
    var data = {};
    form.querySelectorAll("input, select").forEach(function (el) {
      if (!el.name || el.type === "file") {
        return;
      }
      if (el.name.indexOf("[access_key_secret]") !== -1 || el.name.indexOf("[_allow_no_local]") !== -1) {
        return;
      }
      if (el.type === "hidden" && boxNames[el.name]) {
        return;
      }
      if (el.type === "radio" && !el.checked) {
        return;
      }
      if (el.type === "checkbox") {
        data[el.name] = el.checked ? el.value : "";
        return;
      }
      data[el.name] = el.value;
    });
    try {
      sessionStorage.setItem("wpsss-draft", JSON.stringify(data));
    } catch (err) {}
  }

  function restoreDraft(form) {
    if (!form || form.getAttribute("data-wpsss-restored")) {
      return;
    }
    var raw;
    try {
      raw = sessionStorage.getItem("wpsss-draft");
    } catch (err) {
      return;
    }
    if (!raw) {
      return;
    }
    var data;
    try {
      data = JSON.parse(raw);
    } catch (err) {
      return;
    }
    Object.keys(data).forEach(function (name) {
      if (name.indexOf("[driver]") !== -1 || name.indexOf("[site_mode]") !== -1 || name.indexOf("[_allow_no_local]") !== -1) {
        return;
      }
      var els = form.querySelectorAll('[name="' + name + '"]');
      if (!els.length) {
        return;
      }
      var el = els[0];
      for (var i = 0; i < els.length; i++) {
        if (els[i].type === "checkbox") {
          el = els[i];
          break;
        }
      }
      if (el.type === "checkbox") {
        el.checked = data[name] === el.value;
        el.dispatchEvent(new Event("change", { bubbles: true }));
        return;
      }
      if (el.tagName === "SELECT") {
        setSelectValue(el, data[name]);
        el.dispatchEvent(new Event("change", { bubbles: true }));
        return;
      }
      el.value = data[name];
      el.dispatchEvent(new Event("input", { bubbles: true }));
      el.dispatchEvent(new Event("change", { bubbles: true }));
    });
    form.setAttribute("data-wpsss-restored", "1");
  }

  function syncProtect(form) {
    if (!form) {
      return;
    }
    var style = field(form, "image_style");
    var wrap = form.querySelector('[data-wenpai-field="origin_protect"]');
    if (!wrap) {
      return;
    }
    var box = wrap.querySelector('input[type="checkbox"][name$="[origin_protect]"]');
    var hasStyle = !!(style && style.value.trim() !== "");
    if (box) {
      // Kit cannot express "non-empty" depends_on; keep the old lock: an
      // already-on switch stays enabled so it can be turned off.
      box.disabled = !hasStyle && !box.checked;
    }
  }

  function syncKeepLocal(form) {
    if (!form) {
      return;
    }
    var gate = form.querySelector(".js-wpsss-no-local-gate");
    if (!gate) {
      return;
    }
    var box = form.querySelector('input[type="checkbox"][name$="[keep_local]"]');
    var allow = gate.querySelector('input[type="checkbox"][name$="[_allow_no_local]"]');
    var turningOff = !!(box && !box.disabled && !box.checked);
    gate.hidden = !turningOff;
    if (!turningOff && allow) {
      allow.checked = false;
    }
  }

  function currentDriver(form) {
    var cfg = getCfg();
    var el = form.querySelector('[name$="[driver]"]:checked');
    return el ? el.value : cfg.savedDriver || "";
  }

  function currentScene(form) {
    var cfg = getCfg();
    var el = form.querySelector('[name$="[site_mode]"]:checked');
    return el ? el.value : cfg.savedSiteMode || "domestic";
  }

  function hasOption(select, value) {
    return !!(select && value && select.querySelector('option[value="' + value + '"]'));
  }

  function revealChoiceHelp(form, attr) {
    // Choice .d stays visible for every option (progressive disclosure ≠ hide help).
    form.querySelectorAll('.choice input[data-wpsss-disclose="' + attr + '"]').forEach(function (radio) {
      var label = closest(radio, ".choice");
      var help = label ? label.querySelector(".d") : null;
      if (help) {
        help.hidden = false;
      }
    });
  }

  Object.assign(P, {
    getCfg: getCfg,
    askConfirm: askConfirm,
    closest: closest,
    markFocused: markFocused,
    setToggleText: setToggleText,
    syncChoice: syncChoice,
    postForm: postForm,
    field: field,
    setSelectValue: setSelectValue,
    stashDraft: stashDraft,
    restoreDraft: restoreDraft,
    syncProtect: syncProtect,
    syncKeepLocal: syncKeepLocal,
    currentDriver: currentDriver,
    currentScene: currentScene,
    hasOption: hasOption,
    revealChoiceHelp: revealChoiceHelp,
  });
})(window.wpsssAdminParts = window.wpsssAdminParts || {});
