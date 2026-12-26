(function (P) {
  "use strict";

  function bindPullForm(pullForm) {
    if (!pullForm) {
      return;
    }
    var pullApply = pullForm.querySelectorAll("[data-wpsss-need-apply]");
    var pullBox = pullForm.querySelector('input[name="wpsss_pull_confirm"]');
    var pullDel = pullForm.querySelector(".js-wpsss-pull-delete");
    var pullGate = pullForm.querySelector(".js-wpsss-pull-gate");
    var pullExtra = pullForm.querySelector(".js-wpsss-pull-delete-confirm");
    var pullDelOk = pullForm.querySelector('input[name="wpsss_pull_delete_confirm"]');
    var pullHint = pullForm.querySelector(".js-wpsss-pull-hint");
    var pullConfirmText = pullForm.querySelector("#wpsss-pull-confirm-text, .js-wpsss-pull-confirm-text");
    var pullCopy = {
      skip: {
        hint: "仅当 uploads 目录缺少对应文件时从存储桶下载；已有文件保持不变，不修改对外 URL。",
        confirm: "",
        dialog: "",
      },
      rename: {
        hint: "先把现有本地文件改名为「原名-local-时间戳」保留，再写入桶里的文件；媒体库条目与存储路径不变。",
        confirm: "我确认先把已有本地文件改名保留，再写入桶里的文件",
        dialog: "已有本地文件会先改名为「原名-local-时间戳」保留，再写入桶里的文件。是否继续？",
      },
      overwrite: {
        hint: "用存储桶中的文件直接替换 uploads 中的同名文件；替换后无法从回收站恢复。",
        confirm: "我确认覆盖 uploads 中的同名文件",
        dialog: "将覆盖 uploads 中的同名文件，且无法从回收站恢复；默认不删除存储桶对象。是否继续？",
      },
    };
    var pullOne = pullForm.querySelector(".js-wpsss-pull-one");
    var pullId = pullForm.querySelector(".js-wpsss-pull-id");
    var pullScopeHint = pullForm.querySelector(".js-wpsss-pull-scope-hint");
    var pullGo = pullForm.querySelectorAll(".js-wpsss-pull-go");

    function pullMode() {
      var checked = pullForm.querySelector('input[name="wpsss_pull_exist"]:checked');
      return checked && checked.value ? checked.value : "skip";
    }

    function pullScope() {
      var checked = pullForm.querySelector('input[name="wpsss_pull_scope"]:checked');
      return checked && checked.value === "one" ? "one" : "batch";
    }

    function updatePull() {
      var mode = pullMode();
      var scope = pullScope();
      var row = pullCopy[mode] || pullCopy.skip;
      pullForm.setAttribute("data-mode", mode);
      pullForm.setAttribute("data-scope", scope);
      pullForm.querySelectorAll(".wpsss-pull-seg label").forEach(function (label) {
        var radio = label.querySelector("input");
        label.classList.toggle("on", !!(radio && radio.checked));
      });
      if (pullScopeHint) {
        pullScopeHint.textContent = scope === "one"
          ? "仅处理指定的一个附件。编号可在「媒体 → 媒体库」中打开文件后查看（例如 128）。"
          : "对已进桶的附件按媒体库编号从新到旧拉回，一次拉一个；关掉页面即停，再点「拉回」可继续。";
      }
      if (pullOne) {
        pullOne.hidden = scope !== "one";
      }
      if (pullId) {
        pullId.disabled = scope !== "one";
        if (scope !== "one") {
          pullId.value = "";
        }
      }
      if (pullHint) {
        pullHint.textContent = row.hint;
        pullHint.classList.toggle("is-warn", mode === "overwrite");
      }
      if (pullGate) {
        pullGate.hidden = mode === "skip";
      }
      if (mode === "skip" && pullDel) {
        pullDel.checked = false;
        if (pullDelOk) {
          pullDelOk.checked = false;
        }
      }
      if (pullExtra) {
        pullExtra.hidden = !(pullDel && pullDel.checked && mode !== "skip");
      }
      if (pullConfirmText) {
        pullConfirmText.textContent = row.confirm;
      }
      var ok = mode === "skip" || !!(pullBox && pullBox.checked);
      if (pullDel && pullDel.checked && pullDelOk && !pullDelOk.checked) {
        ok = false;
      }
      if (scope === "one" && !(pullId && parseInt(pullId.value, 10) > 0)) {
        ok = false;
      }
      pullForm.classList.toggle("is-confirmed", ok);
      pullGo.forEach(function (btn) {
        if (!btn.getAttribute("data-wpsss-need-apply")) {
          btn.disabled = scope === "one" && !(pullId && parseInt(pullId.value, 10) > 0);
        }
      });
      pullApply.forEach(function (btn) {
        btn.disabled = !ok;
        var label = btn.getAttribute("data-wpsss-label");
        var labelDelete = btn.getAttribute("data-wpsss-label-delete");
        if (label && labelDelete) {
          btn.textContent = pullDel && pullDel.checked ? labelDelete : label;
        }
        btn.removeAttribute("data-wpsss-confirm");
      });
    }

    if (pullBox) {
      pullBox.addEventListener("change", updatePull);
    }
    if (pullDel) {
      pullDel.addEventListener("change", updatePull);
    }
    if (pullDelOk) {
      pullDelOk.addEventListener("change", updatePull);
    }
    pullForm.querySelectorAll('input[name="wpsss_pull_exist"]').forEach(function (radio) {
      radio.addEventListener("change", updatePull);
    });
    pullForm.querySelectorAll('input[name="wpsss_pull_scope"]').forEach(function (radio) {
      radio.addEventListener("change", updatePull);
    });
    if (pullId) {
      pullId.addEventListener("input", updatePull);
    }
    updatePull();
  }

  Object.assign(P, {
    bindPullForm: bindPullForm,
  });
})(window.wpsssAdminParts = window.wpsssAdminParts || {});
