(function () {
  "use strict";

  var P = window.wpsssAdminParts || {};
  var cfg = window.wpsssAdmin || {};
  var copy = cfg.copy || {};

  var askConfirm = P.askConfirm;
  var closest = P.closest;
  var markFocused = P.markFocused;
  var setToggleText = P.setToggleText;
  var syncChoice = P.syncChoice;
  var postForm = P.postForm;
  var field = P.field;
  var restoreDraft = P.restoreDraft;
  var syncProtect = P.syncProtect;
  var syncKeepLocal = P.syncKeepLocal;
  var currentDriver = P.currentDriver;
  var syncAppId = P.syncAppId;
  var applyScene = P.applyScene;
  var applyDriver = P.applyDriver;
  var revertSaved = P.revertSaved;
  var fillCosAppId = P.fillCosAppId;
  var inspectFill = P.inspectFill;
  var bindPullForm = P.bindPullForm;
  var bindOffload = P.bindOffload;
  var bindPullQueue = P.bindPullQueue;

  document.addEventListener(
    "click",
    function (event) {
      var el = event.target && event.target.closest ? event.target.closest("[data-wpsss-confirm]") : null;
      if (!el || el.disabled) {
        return;
      }
      if (el.tagName === "BUTTON" && el.form) {
        return;
      }
      if (!askConfirm(el.getAttribute("data-wpsss-confirm"), el)) {
        event.preventDefault();
        event.stopPropagation();
      }
    },
    true
  );

  var filter = document.getElementById("posts-filter");
  if (filter) {
    filter.addEventListener(
      "submit",
      function (event) {
        var submitter = event.submitter;
        var actionTop = filter.querySelector('select[name="action"]');
        var actionBot = filter.querySelector('select[name="action2"]');
        var isBottom = !!(submitter && submitter.id === "doaction2");
        var primary = isBottom ? actionBot : actionTop;
        var fallback = isBottom ? actionTop : actionBot;
        var value = (primary && primary.value && primary.value !== "-1")
          ? primary.value
          : ((fallback && fallback.value && fallback.value !== "-1") ? fallback.value : "");
        var anchor = (submitter && closest(submitter, ".tablenav"))
          || filter.querySelector(".tablenav.top")
          || filter;
        if (value === "wpsss_pull" && !askConfirm(copy.confirmBulkPull || "确认批量拉回所选附件？本地已有同名文件时会先改名保留。", anchor)) {
          event.preventDefault();
          return;
        }
        if (value === "delete" || value === "delete_all") {
          var checkedBoxes = filter.querySelectorAll('tbody input[type="checkbox"][name="media[]"]:checked, #the-list input[type="checkbox"]:checked');
          var hasOffloaded = false;
          checkedBoxes.forEach(function (cb) {
            var tr = closest(cb, "tr");
            if (tr && tr.querySelector("[data-wpsss-offloaded], a[href*='wpsss_pull_one']")) {
              hasOffloaded = true;
            }
          });
          if (!hasOffloaded && value === "delete_all" && checkedBoxes.length === 0) {
            hasOffloaded = !!filter.querySelector("tbody [data-wpsss-offloaded], tbody a[href*='wpsss_pull_one']");
          }
          if (hasOffloaded && !askConfirm(copy.confirmBulkDelete || "所选附件若已进桶，永久删除会同时删掉桶内对象，没有回收站。先确认本地还有副本。仍要删除吗？", anchor)) {
            event.preventDefault();
          }
        }
      },
      true
    );
    filter.querySelectorAll("tr").forEach(function (tr) {
      if (!tr.querySelector("[data-wpsss-offloaded], a[href*='wpsss_pull_one']")) {
        return;
      }
      tr.querySelectorAll("a.submitdelete, .delete a").forEach(function (a) {
        if (!a.getAttribute("data-wpsss-confirm")) {
          a.setAttribute("data-wpsss-confirm", copy.confirmMediaDelete || "此附件已进桶。永久删除会同时删掉桶内对象，没有回收站。先确认本地还有副本。仍要删除吗？");
        }
      });
    });
  }
  var deleteOne = document.querySelector("#delete-action a.submitdelete");
  if (deleteOne && document.querySelector("#wpsss_attachment .pill.ok, .wpsss-metabox .wpsss-pill.ok")) {
    deleteOne.setAttribute(
      "data-wpsss-confirm",
      copy.confirmMediaDelete || "此附件已进桶。永久删除会同时删掉桶内对象，没有回收站。先确认本地还有副本。仍要删除吗？"
    );
  }

  var app = document.querySelector(".wenpai-app");
  if (!app) {
    return;
  }
  app.classList.add("is-ready");

  app.addEventListener("focusin", function (event) {
    markFocused(event.target, true);
  });
  app.addEventListener("focusout", function (event) {
    markFocused(event.target, false);
  });

  app.querySelectorAll(".choice").forEach(function (label) {
    var input = label.querySelector('input[type="radio"]');
    if (!input) {
      return;
    }
    label.addEventListener("click", function (event) {
      if (input.disabled) {
        var go = label.getAttribute("data-wpsss-goto");
        if (go) {
          event.preventDefault();
          window.location.assign(go);
        }
        return;
      }
      var already = input.checked;
      if (event.target !== input) {
        event.preventDefault();
        if (already) {
          return;
        }
        input.checked = true;
        input.dispatchEvent(new Event("change", { bubbles: true }));
      } else if (already) {
        return;
      }
      syncChoice(input, app);
      if (input.getAttribute("data-wpsss-disclose")) {
        return;
      }
      var form = closest(input, "form.js-wpsss-instant");
      if (form) {
        postForm(form);
      }
    });
    input.addEventListener("change", function () {
      syncChoice(input, app);
      var disclose = input.getAttribute("data-wpsss-disclose");
      var settings = closest(input, "#wpsss-settings-form") || document.getElementById("wpsss-settings-form");
      if (disclose === "site_mode") {
        // Scene only reorders recommended vendors; open the picker so the link is visible.
        applyScene(settings, { revealVendor: true });
        return;
      }
      if (disclose === "driver") {
        applyScene(settings);
        applyDriver(settings);
      }
    });
  });

  app.querySelectorAll(".js-wpsss-switch-form").forEach(function (form) {
    var box = form.querySelector('input[type="checkbox"]');
    var hidden = form.querySelector('input[type="hidden"][data-on-val]');
    if (!box || !hidden) {
      return;
    }
    box.addEventListener("change", function () {
      if (box.disabled) {
        return;
      }
      hidden.value = box.checked ? hidden.getAttribute("data-on-val") : hidden.getAttribute("data-off-val");
      postForm(form);
    });
  });

  app.querySelectorAll(".js-wpsss-toggle").forEach(function (btn) {
    btn.addEventListener("click", function (event) {
      event.preventDefault();
      if (btn.disabled) {
        return;
      }
      var form = closest(btn, "form");
      if (!form) {
        return;
      }
      var on = !btn.classList.contains("on");
      btn.classList.toggle("on", on);
      setToggleText(btn, on);
      postForm(form);
    });
  });

  // Kit switch fields (force_path_style, use_internal, origin_protect,
  // skip_exist, ci_*) are native checkboxes styled by wenpai-admin-ui; no
  // product handler needed.

  app.querySelectorAll("form[data-wpsss-need]").forEach(function (form) {
    var name = form.getAttribute("data-wpsss-need");
    var box = form.querySelector('input[name="' + name + '"]');
    var apply = form.querySelectorAll("[data-wpsss-need-apply]");
    if (!box || apply.length === 0) {
      return;
    }
    function update() {
      var ok = box.checked;
      form.classList.toggle("is-confirmed", ok);
      apply.forEach(function (btn) {
        btn.disabled = !ok;
      });
    }
    box.addEventListener("change", update);
    update();
  });

  var pullForm = app.querySelector(".js-wpsss-pull-form");
  if (pullForm) {
    bindPullForm(pullForm);
  }

  app.querySelectorAll(".js-wpsss-offload-form").forEach(bindOffload);

  if (pullForm) {
    bindPullQueue(pullForm);
  }

  var settingsFormGate = document.getElementById("wpsss-settings-form");
  if (settingsFormGate) {
    settingsFormGate.addEventListener(
      "submit",
      function (event) {
        var keepBox = settingsFormGate.querySelector('input[type="checkbox"][name$="[keep_local]"]');
        var gate = settingsFormGate.querySelector(".js-wpsss-no-local-gate");
        var allow = gate ? gate.querySelector('input[type="checkbox"][name$="[_allow_no_local]"]') : null;
        if (keepBox && !keepBox.disabled && !keepBox.checked && gate && allow && !allow.checked) {
          gate.hidden = false;
          if (typeof window.wenpaiToast === "function") {
            window.wenpaiToast("关闭本地备份须先勾选下方风险确认项。", "warn");
          }
          allow.focus();
          event.preventDefault();
          event.stopImmediatePropagation();
        }
      },
      true
    );
  }

  app.querySelectorAll("form").forEach(function (form) {
    form.addEventListener(
      "submit",
      function (event) {
        var btn = event.submitter;
        var hasGate = !!form.querySelector(".wenpai-gate, .wpsss-gate");
        if (!hasGate) {
          var msg = (btn && btn.getAttribute("data-wpsss-confirm")) || form.getAttribute("data-wpsss-confirm");
          if (form.querySelector('input[name="wpsss_pull_delete"]:checked')) {
            msg = copy.confirmPullDelete || msg;
          }
          if (msg && !askConfirm(msg, btn || form)) {
            event.preventDefault();
            event.stopImmediatePropagation();
            return;
          }
        }
        form.classList.add("is-busy");
        // 提交条目列表在 submit 处理器跑完之后才构建：此刻禁用 submitter 会让它的
        // name/value 不进 POST（「从头」会变成普通补传）。submitter 延后一拍再禁。
        var submitter = event.submitter;
        form.querySelectorAll("button").forEach(function (item) {
          if (item !== submitter) {
            item.disabled = true;
          }
        });
        if (submitter) {
          window.setTimeout(function () {
            submitter.disabled = true;
          }, 0);
        }
      },
      true
    );
  });

  var flash = app.querySelector(".wpsss-notice-wrap .notice.ok");
  if (flash) {
    window.setTimeout(function () {
      var wrap = closest(flash, ".wpsss-notice-wrap");
      if (wrap) {
        wrap.classList.add("is-gone");
      }
    }, 8000);
  }

  var setupForm = document.getElementById("wpsss-setup-step2");
  if (setupForm) {
    fillCosAppId(setupForm);
    setupForm.querySelectorAll("[data-wpsss-setup-driver]").forEach(function (input) {
      input.addEventListener("change", function () {
        var next = new URL(window.location.href);
        next.searchParams.set("preview_driver", input.value);
        window.location.assign(next.toString());
      });
    });
    var setupBucket = setupForm.querySelector(".js-wpsss-bucket");
    if (setupBucket) {
      setupBucket.addEventListener("blur", function () {
        fillCosAppId(setupForm);
      });
    }
  }

  var settingsForm = document.getElementById("wpsss-settings-form");
  if (settingsForm) {
    if (/preview_/.test(window.location.search)) {
      restoreDraft(settingsForm);
    }
    applyScene(settingsForm);
    applyDriver(settingsForm);
    syncProtect(settingsForm);
    if (typeof syncKeepLocal === "function") {
      syncKeepLocal(settingsForm);
    }
    fillCosAppId(settingsForm);
    var keepBox = settingsForm.querySelector('input[type="checkbox"][name$="[keep_local]"]');
    if (keepBox && typeof syncKeepLocal === "function") {
      keepBox.addEventListener("change", function () {
        syncKeepLocal(settingsForm);
      });
    }
    var revert = document.querySelector(".js-wpsss-revert");
    if (revert) {
      revert.addEventListener("click", function (event) {
        event.preventDefault();
        revertSaved(settingsForm);
      });
    }
    var s3preset = settingsForm.querySelector('select[name$="[s3_preset]"]');
    if (s3preset) {
      s3preset.addEventListener("change", function () {
        syncAppId(settingsForm, currentDriver(settingsForm));
      });
    }
    var styleInput = field(settingsForm, "image_style");
    if (styleInput) {
      styleInput.addEventListener("input", function () {
        syncProtect(settingsForm);
      });
    }
    var bucket = field(settingsForm, "bucket");
    if (bucket) {
      bucket.addEventListener("blur", function () {
        fillCosAppId(settingsForm);
      });
    }
  }

  // Kit field action 「读取桶信息」: the kit button posts wpsss_options[...]
  // and shows the result line itself; we only fill the suggested values.
  document.addEventListener("wenpai:action", function (event) {
    var detail = event.detail || {};
    if (detail.action !== "wpsss_inspect_bucket" || !detail.ok || !detail.data) {
      return;
    }
    var form = document.getElementById("wpsss-settings-form");
    if (form) {
      fillCosAppId(form);
      inspectFill(form, detail.data);
    }
  });
})();
