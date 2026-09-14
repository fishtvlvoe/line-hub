/* global liff, voiceHubLiffBridgeConfig */
(function () {
    'use strict';

    var cfg = window.voiceHubLiffBridgeConfig || {};

    function statusEl() {
        return document.getElementById('vhBridgeStatus');
    }

    function updateStatus(text) {
        var el = statusEl();
        if (el) el.textContent = text;
    }

    function showError(text) {
        updateStatus('');
        var errEl = document.getElementById('vhBridgeError');
        if (errEl) {
            errEl.textContent = text;
            errEl.style.display = 'block';
        }
        var retryEl = document.getElementById('vhBridgeRetry');
        if (retryEl) retryEl.style.display = 'inline-block';
    }

    /**
     * 把 LIFF access token 用一般 HTML form POST（非 AJAX）交回
     * Line Hub 既有的驗證/建帳/綁定端點。整頁刷新後不再呼叫
     * liff.init()，所以不會撞到「同一個 LIFF webview 不能切換
     * liffId」的平台限制。
     */
    function submitToLineHub(accessToken, isFriend) {
        var form = document.createElement('form');
        form.method = 'POST';
        form.action = cfg.verifyUrl;
        form.style.display = 'none';

        function addField(name, value) {
            var input = document.createElement('input');
            input.type = 'hidden';
            input.name = name;
            input.value = value;
            form.appendChild(input);
        }

        addField('_wpnonce', cfg.verifyNonce);
        addField('liff_access_token', accessToken);
        addField('liff_is_friend', isFriend ? '1' : '0');
        addField('redirect', cfg.redirect);

        document.body.appendChild(form);
        updateStatus('登入成功，正在跳轉...');
        form.submit();
    }

    async function start() {
        if (!cfg.liffId || !cfg.verifyUrl) {
            showError('LINE 登入設定不完整，請聯絡管理員。');
            return;
        }

        try {
            updateStatus('正在初始化...');
            await liff.init({ liffId: cfg.liffId });

            if (!liff.isLoggedIn()) {
                updateStatus('正在導向 LINE 登入...');
                liff.login({ redirectUri: window.location.href });
                return;
            }

            var accessToken = liff.getAccessToken();
            if (!accessToken) {
                showError('無法取得 LINE 登入憑證，請重新嘗試。');
                return;
            }

            var isFriend = false;
            try {
                var friendship = await liff.getFriendship();
                isFriend = !!(friendship && friendship.friendFlag);
            } catch (e) {
                // 好友狀態非必要資訊，取不到就當作非好友，不阻擋登入流程
            }

            submitToLineHub(accessToken, isFriend);
        } catch (err) {
            showError('LIFF 初始化失敗：' + (err && err.message ? err.message : String(err)));
        }
    }

    start();
}());
