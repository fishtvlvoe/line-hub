/**
 * Voice product listing LIFF page controller.
 */
(function () {
  const cfg = window.voiceHubConfig || {};
  const state = {
    disclosureAccepted: false,
    attachmentId: null,
    session: null,
    mediaRecorder: null,
  };

  const els = {
    disclosure: document.getElementById("vhDisclosure"),
    disclosureAccept: document.getElementById("vhDisclosureAccept"),
    photoInput: document.getElementById("vhPhotoInput"),
    photoPreview: document.getElementById("vhPhotoPreview"),
    photoStatus: document.getElementById("vhPhotoStatus"),
    photoPrompt: document.getElementById("vhPhotoPrompt"),
    micBtn: document.getElementById("vhMicBtn"),
    micStatus: document.getElementById("vhMicStatus"),
    confirm: document.getElementById("vhConfirm"),
    name: document.getElementById("vhName"),
    price: document.getElementById("vhPrice"),
    quantity: document.getElementById("vhQuantity"),
    confirmBtn: document.getElementById("vhConfirmBtn"),
    cancelBtn: document.getElementById("vhCancelBtn"),
    error: document.getElementById("vhError"),
    success: document.getElementById("vhSuccess"),
  };

  function showDisclosure() {
    els.disclosure.hidden = false;
    setMicEnabled(false);
  }

  function setMicEnabled(enabled) {
    els.micBtn.disabled = !enabled;
    els.micBtn.setAttribute("aria-disabled", enabled ? "false" : "true");
  }

  function refreshMicGate() {
    const ok = state.disclosureAccepted && !!state.attachmentId;
    setMicEnabled(ok);
    if (!state.attachmentId) {
      // Keep prompt ready; shown on mic tap without photo.
    }
  }

  function normalizeForPreview(args) {
    return {
      name: String(args.name || "").trim(),
      price: Number(args.price),
      quantity: args.quantity == null || args.quantity === "" ? "" : Number(args.quantity),
      original_price: null,
      type: "simple",
    };
  }

  function showConfirm(data) {
    els.confirm.hidden = false;
    els.name.value = data.name;
    els.price.value = String(data.price);
    els.quantity.value = data.quantity === "" || data.quantity == null ? "" : String(data.quantity);
    els.error.hidden = true;
    els.success.hidden = true;
  }

  async function uploadPhoto(file) {
    const form = new FormData();
    form.append("photo", file);
    els.photoStatus.textContent = "上傳中…";
    const res = await fetch(cfg.restUrl + "/photo", {
      method: "POST",
      headers: { "X-WP-Nonce": cfg.nonce || "" },
      body: form,
    });
    const body = await res.json().catch(function () {
      return {};
    });
    if (!res.ok) {
      throw new Error(body.message || "upload_failed");
    }
    state.attachmentId = body.attachmentId || body.pendingProductImage;
    els.photoStatus.textContent = "照片已就緒 (#" + state.attachmentId + ")";
    els.photoPreview.innerHTML = "";
    const img = document.createElement("img");
    img.alt = "preview";
    img.src = URL.createObjectURL(file);
    els.photoPreview.appendChild(img);
    refreshMicGate();
  }

  async function startVoice() {
    if (!state.attachmentId) {
      els.photoPrompt.hidden = false;
      els.micStatus.textContent = "";
      return;
    }
    els.photoPrompt.hidden = true;
    els.micStatus.textContent = "連線中…";

    try {
      state.session = await window.VoiceHubClient.connectVoiceSession(
        function (name, args) {
          if (name === "submit_product") {
            showConfirm(normalizeForPreview(args || {}));
            if (state.session) {
              state.session.disconnect();
              state.session = null;
            }
            return { success: true, message: "請在網頁確認後送出" };
          }
          return { success: false, message: "unknown_tool" };
        },
        {
          sessionUrl: cfg.restUrl + "/session",
          nonce: cfg.nonce,
          onStatus: function (status) {
            if (status === "voice_hub_usage_cap") {
              els.micStatus.textContent = "語音額度已用完（voice quota reached）";
              return;
            }
            if (status === "session_failed" || status === "voice_hub_session_unavailable") {
              els.micStatus.textContent = "語音連線失敗，請重試";
              return;
            }
            els.micStatus.textContent = status;
          },
        }
      );
    } catch (err) {
      const code = (err && err.code) || "";
      if (code === "voice_hub_usage_cap") {
        els.micStatus.textContent = "語音額度已用完（voice quota reached）";
      } else {
        els.micStatus.textContent = "語音連線失敗，請重試";
      }
    }
  }

  async function confirmProduct() {
    els.error.hidden = true;
    els.success.hidden = true;
    const payload = {
      name: els.name.value,
      price: Number(els.price.value),
      quantity: els.quantity.value === "" ? null : Number(els.quantity.value),
      original_price: null,
    };
    const res = await fetch(cfg.restUrl + "/products", {
      method: "POST",
      headers: {
        "Content-Type": "application/json",
        "X-WP-Nonce": cfg.nonce || "",
      },
      body: JSON.stringify(payload),
    });
    const body = await res.json().catch(function () {
      return {};
    });
    if (!res.ok) {
      els.error.hidden = false;
      els.error.textContent = body.message || "建立失敗";
      return;
    }
    els.success.hidden = false;
    els.success.textContent = "商品已建立 #" + body.product_id;
  }

  function cancelConfirm() {
    els.confirm.hidden = true;
    // Cancel creates nothing; leave pending_product_* for existing timeout.
  }

  els.disclosureAccept.addEventListener("click", function () {
    state.disclosureAccepted = true;
    els.disclosure.hidden = true;
    refreshMicGate();
  });

  els.photoInput.addEventListener("change", function () {
    const file = els.photoInput.files && els.photoInput.files[0];
    if (!file) return;
    uploadPhoto(file).catch(function (err) {
      els.photoStatus.textContent = "上傳失敗：" + (err.message || err);
    });
  });

  els.micBtn.addEventListener("click", function () {
    startVoice();
  });

  els.confirmBtn.addEventListener("click", function () {
    confirmProduct().catch(function (err) {
      els.error.hidden = false;
      els.error.textContent = String(err.message || err);
    });
  });

  els.cancelBtn.addEventListener("click", cancelConfirm);

  // First page load in a session: show disclosure before mic usable.
  showDisclosure();
})();
