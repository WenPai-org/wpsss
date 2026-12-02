(function (P) {
  "use strict";

  var getCfg = P.getCfg;

  function bindOffload(form) {
    var cfg = getCfg();
    var runBtn = form.querySelector(".js-wpsss-offload-run");
    var stopBtn = form.querySelector(".js-wpsss-offload-stop");
    var progress = form.querySelector(".js-wpsss-offload-progress") || form.querySelector(".wenpai-task-meta");
    var bar = form.querySelector(".js-wpsss-offload-bar") || form.querySelector(".wenpai-task-bar");
    var barFill = bar ? (bar.querySelector("i") || bar.querySelector("span")) : null;
    if (!runBtn || !cfg.ajaxUrl || !cfg.offloadNonce) {
      return;
    }
    var running = false;
    var halt = false;
    var failStreak = 0;
    var totals = { ok: 0, fail: 0, skip: 0 };
    var baseline = 0;

    function setBar(done, remaining) {
      if (!bar || !barFill) {
        return;
      }
      bar.hidden = false;
      var pct = baseline > 0 ? Math.min(100, Math.round((done / baseline) * 100)) : 0;
      barFill.style.width = pct + "%";
      return pct;
    }

    function setProgress(text) {
      if (progress) {
        progress.textContent = text;
      }
    }

    function idle() {
      running = false;
      form.classList.remove("is-busy");
      form.querySelectorAll("button").forEach(function (btn) {
        if (btn === stopBtn) {
          return;
        }
        btn.disabled = false;
      });
      if (stopBtn) {
        stopBtn.hidden = true;
        stopBtn.disabled = false;
      }
    }

    function tick() {
      if (!running || halt) {
        idle();
        if (halt && (totals.ok + totals.fail + totals.skip) > 0) {
          setProgress("已暂停。本轮成功 " + totals.ok + "，失败 " + totals.fail + "，跳过 " + totals.skip + "。");
        }
        return;
      }
      var body = new URLSearchParams();
      body.set("action", "wpsss_offload_tick");
      body.set("nonce", cfg.offloadNonce);
      if (form.querySelector('[name="wpsss_retry"]') || (form.querySelector('[name="source"]') && form.querySelector('[name="source"]').value === "failed")) {
        body.set("source", "failed");
      }
      fetch(cfg.ajaxUrl, {
        method: "POST",
        credentials: "same-origin",
        headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
        body: body.toString(),
      })
        .then(function (res) {
          return res.json();
        })
        .then(function (json) {
          if (!json || !json.success) {
            running = false;
            idle();
            setProgress((json && json.data && json.data.message) || "补传已停止：服务器没有返回结果，请稍后重试。");
            return;
          }
          var data = json.data || {};
          if (data.busy) {
            setProgress("队列正被另一个任务使用，稍候自动继续…");
            window.setTimeout(tick, 2500);
            return;
          }
          totals.ok += data.ok || 0;
          totals.fail += data.fail || 0;
          totals.skip += data.skip || 0;
          var left = body.get("source") === "failed" ? (data.failed || 0) : (data.pending || 0);
          var processed = totals.ok + totals.fail + totals.skip;
          if (baseline === 0 && (processed + left) > 0) {
            baseline = processed + left;
          }
          var pct = setBar(processed, left);
          if ((data.fail || 0) > 0 && !(data.ok > 0)) {
            failStreak++;
          } else {
            failStreak = 0;
          }
          if (failStreak >= 5) {
            running = false;
            idle();
            setProgress("页面补传连续 5 轮失败，已暂停。请到「工具 → 排障」查明原因后再重试。");
            return;
          }
          setProgress((typeof pct === "number" ? pct + "% · " : "") + "本轮成功 " + totals.ok + "，失败 " + totals.fail + "，还剩 " + (left || 0) + "。");
          if (data.error) {
            setProgress((progress ? progress.textContent + " " : "") + data.error);
          }
          if (data.done) {
            running = false;
            idle();
            if (barFill) {
              barFill.style.width = "100%";
            }
            setProgress("本轮结束：成功 " + totals.ok + "，失败 " + totals.fail + "，跳过 " + totals.skip + "。");
            var hint = form.querySelector(".js-wpsss-offload-hint");
            if (hint && (left || 0) === 0) {
              hint.textContent = (data.failed || 0) > 0
                ? "待补传已清完，剩 " + (data.failed || 0) + " 个失败项。到「工具 → 排障」查明原因，再点「重试失败项」。"
                : "全部附件已进桶，新上传会自动进桶。";
            }
            if (runBtn && (left || 0) === 0) {
              runBtn.disabled = true;
            }
            return;
          }
          var delay = (data.fail || 0) > 0 ? Math.min(5000, 200 * Math.pow(2, failStreak)) : 40;
          window.setTimeout(tick, delay);
        })
        .catch(function () {
          running = false;
          idle();
          setProgress("网络中断，已暂停。可再点「开始补传」继续。");
        });
    }

    if (stopBtn) {
      stopBtn.addEventListener("click", function () {
        halt = true;
        stopBtn.disabled = true;
        var stopBody = new URLSearchParams();
        stopBody.set("action", "wpsss_offload_tick");
        stopBody.set("nonce", cfg.offloadNonce);
        stopBody.set("stop", "1");
        fetch(cfg.ajaxUrl, {
          method: "POST",
          credentials: "same-origin",
          headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
          body: stopBody.toString(),
        }).catch(function () {});
      });
    }

    form.addEventListener(
      "submit",
      function (event) {
        var btn = event.submitter;
        if (btn && btn.name === "wpsss_offload_reset") {
          return;
        }
        if (!cfg.offloadNonce) {
          return;
        }
        event.preventDefault();
        event.stopImmediatePropagation();
        if (running) {
          return;
        }
        totals = { ok: 0, fail: 0, skip: 0 };
        failStreak = 0;
        baseline = 0;
        if (barFill) {
          barFill.style.width = "0%";
        }
        halt = false;
        running = true;
        form.classList.add("is-busy");
        if (runBtn) {
          runBtn.disabled = true;
        }
        if (stopBtn) {
          stopBtn.hidden = false;
          stopBtn.disabled = false;
        }
        setProgress("开始补传…");
        tick();
      },
      true
    );
  }

  /**
   * 批量拉回走 admin-ajax 一次拉一个附件；预览与「单个附件」仍走同步 POST。
   * 挂在通用提交处理器之前注册（同 capture 阶段按注册顺序执行），
   * 先问确认再接管提交，避免通用处理器把表单按普通 POST 发出去。
   */
  function bindPullQueue(form) {
    var cfg = getCfg();
    var runBtn = form.querySelector(".js-wpsss-pull-run");
    var stopBtn = form.querySelector(".js-wpsss-pull-stop");
    var progress = form.querySelector(".js-wpsss-pull-progress");
    var bar = form.querySelector(".js-wpsss-pull-bar");
    if (!runBtn || !cfg.ajaxUrl || !cfg.pullNonce) {
      return;
    }
    var running = false;
    var halt = false;
    var failStreak = 0;
    var totals = { ok: 0, fail: 0, skip: 0, renamed: 0 };

    function setProgress(text) {
      if (progress) {
        progress.textContent = text;
      }
    }

    function idle() {
      running = false;
      form.classList.remove("is-busy");
      form.querySelectorAll("button").forEach(function (btn) {
        if (btn === stopBtn) {
          return;
        }
        btn.disabled = false;
      });
      if (stopBtn) {
        stopBtn.hidden = true;
        stopBtn.disabled = false;
      }
      if (bar) {
        bar.hidden = true;
      }
    }

    function isBatchScope() {
      var checked = form.querySelector(".js-wpsss-pull-scope:checked");
      return !checked || checked.value !== "one";
    }

    function tick() {
      if (!running || halt) {
        idle();
        if (halt && (totals.ok + totals.fail + totals.skip) > 0) {
          setProgress("已暂停。本轮已拉回 " + totals.ok + "，失败 " + totals.fail + "。");
        }
        return;
      }
      var body = new URLSearchParams(new FormData(form));
      body.set("action", "wpsss_pull_tick");
      body.set("nonce", cfg.pullNonce);
      fetch(cfg.ajaxUrl, {
        method: "POST",
        credentials: "same-origin",
        headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
        body: body.toString(),
      })
        .then(function (res) {
          return res.json();
        })
        .then(function (json) {
          if (!json || !json.success) {
            running = false;
            idle();
            setProgress((json && json.data && json.data.message) || "拉回已停止：服务器没有返回结果，请稍后重试。");
            return;
          }
          var data = json.data || {};
          totals.ok += data.ok || 0;
          totals.fail += data.fail || 0;
          totals.skip += data.skip || 0;
          totals.renamed += data.renamed || 0;
          if ((data.fail || 0) > 0 && !(data.ok > 0)) {
            failStreak++;
          } else {
            failStreak = 0;
          }
          if (failStreak >= 5) {
            running = false;
            idle();
            setProgress("页面补传连续 5 轮失败，已暂停。请到「工具 → 排障」查明原因后再继续。");
            return;
          }
          var line = "本轮已拉回 " + totals.ok + "，失败 " + totals.fail;
          if (totals.renamed > 0) {
            line += "，改名保留 " + totals.renamed;
          }
          line += data.cursor > 0 ? "。处理到编号 " + data.cursor + "。" : "。";
          setProgress(line);
          if (data.error) {
            setProgress((progress ? progress.textContent + " " : "") + data.error);
          }
          if (data.done) {
            running = false;
            idle();
            var doneLine = "拉回结束。已拉回 " + totals.ok + "，失败 " + totals.fail + "，跳过 " + totals.skip + "。";
            setProgress(doneLine);
            return;
          }
          var delay = (data.fail || 0) > 0 ? Math.min(5000, 200 * Math.pow(2, failStreak)) : 60;
          window.setTimeout(tick, delay);
        })
        .catch(function () {
          running = false;
          idle();
          setProgress("网络中断，已暂停。可再点「拉回」继续。");
        });
    }

    if (stopBtn) {
      stopBtn.addEventListener("click", function () {
        halt = true;
        stopBtn.disabled = true;
      });
    }

    form.addEventListener(
      "submit",
      function (event) {
        var btn = event.submitter;
        if (!btn || btn.name !== "wpsss_pull_apply" || btn.value !== "1") {
          return;
        }
        if (!isBatchScope()) {
          return;
        }
        /* 确认门用 .wenpai-gate 勾选，不再弹 window.confirm（对照 WPSlug / kit）。 */
        event.preventDefault();
        event.stopImmediatePropagation();
        if (running) {
          return;
        }
        totals = { ok: 0, fail: 0, skip: 0, renamed: 0 };
        failStreak = 0;
        halt = false;
        running = true;
        form.classList.add("is-busy");
        if (runBtn) {
          runBtn.disabled = true;
        }
        if (stopBtn) {
          stopBtn.hidden = false;
          stopBtn.disabled = false;
        }
        if (bar) {
          bar.hidden = false;
        }
        setProgress("开始拉回…");
        tick();
      },
      true
    );
  }

  Object.assign(P, {
    bindOffload: bindOffload,
    bindPullQueue: bindPullQueue,
  });
})(window.wpsssAdminParts = window.wpsssAdminParts || {});
