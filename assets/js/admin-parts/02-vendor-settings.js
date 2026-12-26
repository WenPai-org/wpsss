(function (P) {
  "use strict";

  var getCfg = P.getCfg;
  var closest = P.closest;
  var field = P.field;
  var setSelectValue = P.setSelectValue;
  var currentDriver = P.currentDriver;
  var currentScene = P.currentScene;
  var hasOption = P.hasOption;
  var revealChoiceHelp = P.revealChoiceHelp;

  function fillRegions(form, driver) {
    var cfg = getCfg();
    var select = form.querySelector('select[name$="[region]"]');
    if (!select || !cfg.regions || !cfg.regions[driver]) {
      return;
    }
    var keep = select.value;
    var groups = cfg.regions[driver];
    var labels = { cn: "国内", overseas: "海外" };
    select.innerHTML = "";
    ["cn", "overseas"].forEach(function (gid) {
      var map = groups[gid] || {};
      var keys = Object.keys(map);
      if (!keys.length) {
        return;
      }
      var og = document.createElement("optgroup");
      og.label = labels[gid];
      keys.forEach(function (id) {
        var opt = document.createElement("option");
        opt.value = id;
        opt.textContent = map[id];
        og.appendChild(opt);
      });
      select.appendChild(og);
    });
    if (hasOption(select, keep)) {
      select.value = keep;
    } else if (driver === cfg.savedDriver && hasOption(select, cfg.savedRegion)) {
      select.value = cfg.savedRegion;
    } else if (cfg.defaults && cfg.defaults[driver]) {
      select.value = cfg.defaults[driver];
    }
    // Kit depends_on (origin_region accelerate check) listens for change.
    select.dispatchEvent(new Event("change", { bubbles: true }));
  }

  function syncS3Preset(form, driver) {
    var cfg = getCfg();
    var select = form.querySelector('select[name$="[s3_preset]"]');
    if (!select) {
      return;
    }
    var locked = cfg.lockedPreset && cfg.lockedPreset[driver];
    var copy = cfg.copy || {};
    if (locked) {
      select.value = locked;
      // Disabled controls do not submit; sanitize() forces the same preset
      // for volc-tos / gcs anyway.
      select.disabled = true;
    } else {
      select.disabled = false;
    }
    var wrap = closest(select, ".wenpai-field");
    var desc = wrap ? wrap.querySelector(".wenpai-field__desc") : null;
    if (desc) {
      desc.textContent = locked
        ? (driver === "gcs" ? copy.gcsHelp || "" : copy.tosHelp || "")
        : copy.s3Help || "";
    }
    select.dispatchEvent(new Event("change", { bubbles: true }));
  }

  function syncAppId(form, driver) {
    var cfg = getCfg();
    var wrap = form.querySelector('[data-wenpai-field="app_id"]');
    if (!wrap) {
      return;
    }
    var preset = field(form, "s3_preset");
    var r2 = driver === "s3-compat" && preset && preset.value === "r2";
    var copy = cfg.copy || {};
    var label = wrap.querySelector(".wenpai-field__label");
    var desc = wrap.querySelector(".wenpai-field__desc");
    if (label) {
      label.textContent = r2 ? copy.appIdR2 || "" : copy.appIdCos || "";
    }
    if (desc) {
      desc.textContent = r2 ? copy.appIdR2Help || "" : copy.appIdCosHelp || "";
    }
  }

  function updateVendorSummary(form, driver) {
    var cfg = getCfg();
    var details = form.querySelector(".wpsss-vendor-more");
    if (!details) {
      return;
    }
    var title = details.querySelector(".js-wpsss-vendor-title");
    var help = details.querySelector(".js-wpsss-vendor-help");
    var tile = details.querySelector(".js-wpsss-vendor-badge");
    var dirty = driver !== cfg.savedDriver;
    if (title && cfg.drivers) {
      title.textContent = cfg.drivers[driver] || driver;
    }
    if (help) {
      help.textContent = dirty
        ? (cfg.copy && cfg.copy.preview) || "正在预览，尚未保存。"
        : (cfg.driverHelp && cfg.driverHelp[driver]) || "";
    }
    var radio = form.querySelector('.choice input[name$="[driver]"][value="' + driver + '"]');
    var src = radio ? closest(radio, ".choice") : null;
    var mark = src ? src.querySelector(".wpsss-vendor-badge, .vendor-tile") : null;
    if (tile && mark) {
      tile.innerHTML = mark.innerHTML;
    }
    if (tile) {
      tile.classList.toggle("ok", !!cfg.configured && !dirty);
    }
  }

  function syncPreview(form) {
    var cfg = getCfg();
    var banner = document.querySelector(".wpsss-preview-banner");
    var dirty = currentDriver(form) !== cfg.savedDriver || currentScene(form) !== cfg.savedSiteMode;
    if (banner) {
      banner.hidden = !dirty;
      var text = banner.querySelector(".js-wpsss-preview-text");
      if (text && dirty) {
        var sm = currentScene(form);
        var dr = currentDriver(form);
        var modes = cfg.siteModes || {};
        var drivers = cfg.drivers || {};
        text.textContent =
          "正在预览「" +
          ((modes[sm] && modes[sm].label) || sm) +
          " · " +
          (drivers[dr] || dr) +
          "」，尚未保存。当前生效：「" +
          ((modes[cfg.savedSiteMode] && modes[cfg.savedSiteMode].label) || cfg.savedSiteMode) +
          " · " +
          (drivers[cfg.savedDriver] || cfg.savedDriver) +
          "」。";
      }
    }
    var meta = form.querySelector(".js-wpsss-save-meta");
    if (meta && cfg.copy) {
      meta.textContent = dirty ? cfg.copy.savePreview : cfg.copy.saveDefault;
    }
  }

  function revealVendorPicker(form) {
    var details = form.querySelector(".wpsss-vendor-more");
    if (!details) {
      return;
    }
    var wasOpen = details.open;
    details.open = true;
    if (wasOpen) {
      return;
    }
    var card = details.closest("#wpsss-vendor") || details;
    var reduce =
      window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches;
    try {
      card.scrollIntoView({ behavior: reduce ? "auto" : "smooth", block: "nearest" });
    } catch (err) {
      card.scrollIntoView(true);
    }
  }

  function applyScene(form, opts) {
    if (!form) {
      return;
    }
    var cfg = getCfg();
    opts = opts || {};
    var mode = currentScene(form);
    var driver = currentDriver(form);
    var order = (cfg.groupOrder && cfg.groupOrder[mode]) || ["cn", "intl"];
    var grid = form.querySelector(".wpsss-vendor-grid");
    if (grid) {
      var groups = {};
      grid.querySelectorAll(".js-wpsss-vendor-group").forEach(function (g) {
        groups[g.getAttribute("data-wpsss-group")] = g;
      });
      order.forEach(function (gid) {
        if (groups[gid]) {
          groups[gid].hidden = false;
          grid.appendChild(groups[gid]);
        }
      });
      Object.keys(groups).forEach(function (gid) {
        if (order.indexOf(gid) !== -1) {
          return;
        }
        var keep = driver && groups[gid].querySelector('input[value="' + driver + '"]');
        groups[gid].hidden = !keep;
        if (keep) {
          grid.appendChild(groups[gid]);
        }
      });
    }
    if (opts.revealVendor) {
      revealVendorPicker(form);
    }
    revealChoiceHelp(form, "site_mode");
    syncPreview(form);
  }

  function syncUrlAccess(form, driver) {
    var cfg = getCfg();
    var select = form.querySelector('select[name$="[url_access]"]');
    if (!select || !Array.isArray(cfg.signedDrivers)) {
      return;
    }
    var supports = cfg.signedDrivers.indexOf(driver) !== -1;
    var signedOpt = select.querySelector('option[value="signed"]');
    if (signedOpt) {
      signedOpt.disabled = !supports;
    }
    if (!supports && select.value === "signed") {
      select.value = "public";
      select.dispatchEvent(new Event("change", { bubbles: true }));
    }
  }

  function applyDriver(form) {
    if (!form) {
      return;
    }
    var cfg = getCfg();
    var driver = currentDriver(form);
    // Field visibility is kit depends_on (data-wenpai-depends-on); the driver
    // radio change event already re-evaluates it. This only syncs the dynamic
    // bits kit cannot express.
    fillRegions(form, driver);
    var bucketWrap = form.querySelector('[data-wenpai-field="bucket"]');
    var bucketHelp = bucketWrap ? bucketWrap.querySelector(".wenpai-field__desc") : null;
    if (bucketHelp) {
      bucketHelp.textContent =
        (cfg.bucketHelp && cfg.bucketHelp[driver]) || (cfg.copy && cfg.copy.bucketFallback) || "仅填写桶名";
    }
    syncS3Preset(form, driver);
    syncAppId(form, driver);
    syncUrlAccess(form, driver);
    updateVendorSummary(form, driver);
    revealChoiceHelp(form, "driver");
    syncPreview(form);
  }

  function revertSaved(form) {
    var cfg = getCfg();
    var scene = form.querySelector('[name$="[site_mode]"][value="' + cfg.savedSiteMode + '"]');
    var drv = form.querySelector('[name$="[driver]"][value="' + cfg.savedDriver + '"]');
    if (scene) {
      scene.checked = true;
      scene.dispatchEvent(new Event("change", { bubbles: true }));
    }
    if (drv) {
      drv.checked = true;
      drv.dispatchEvent(new Event("change", { bubbles: true }));
    }
    applyScene(form);
    applyDriver(form);
  }

  function fillCosAppId(form) {
    if (!form) {
      return;
    }
    var bucket = field(form, "bucket");
    var app = field(form, "app_id");
    if (!bucket || !app || app.value) {
      return;
    }
    var match = bucket.value.trim().match(/-(\d{8,})$/);
    if (match) {
      app.value = match[1];
      app.dispatchEvent(new Event("input", { bubbles: true }));
      app.dispatchEvent(new Event("change", { bubbles: true }));
    }
  }

  function inspectFill(form, data) {
    if (!form || !data) {
      return;
    }
    var region = form.querySelector('select[name$="[region]"]');
    if (region && data.region) {
      setSelectValue(region, data.region);
      region.dispatchEvent(new Event("change", { bubbles: true }));
    }
    var accessEl = form.querySelector('select[name$="[url_access]"]');
    if (accessEl && data.url_access) {
      accessEl.value = data.url_access;
      accessEl.dispatchEvent(new Event("change", { bubbles: true }));
    }
    var app = field(form, "app_id");
    if (app && data.app_id && !app.value) {
      app.value = data.app_id;
      app.dispatchEvent(new Event("change", { bubbles: true }));
    }
    var domain = field(form, "custom_domain");
    if (domain && data.custom_domain && !domain.value) {
      domain.value = data.custom_domain;
      domain.dispatchEvent(new Event("input", { bubbles: true }));
      domain.dispatchEvent(new Event("change", { bubbles: true }));
    }
    syncAppId(form, currentDriver(form));
  }

  Object.assign(P, {
    fillRegions: fillRegions,
    syncS3Preset: syncS3Preset,
    syncAppId: syncAppId,
    updateVendorSummary: updateVendorSummary,
    syncPreview: syncPreview,
    revealVendorPicker: revealVendorPicker,
    applyScene: applyScene,
    applyDriver: applyDriver,
    revertSaved: revertSaved,
    fillCosAppId: fillCosAppId,
    inspectFill: inspectFill,
  });
})(window.wpsssAdminParts = window.wpsssAdminParts || {});
