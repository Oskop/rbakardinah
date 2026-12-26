@php
    $isAuthentikGuardActive = Auth::check()
        && session('authentik_oidc_authenticated', false)
        && config('authentik_oidc.enabled', false)
        && config('authentik_oidc.sync_session', true);
@endphp

@if ($isAuthentikGuardActive)
    @php
        $authentikGuardConfig = [
            'statusUrl' => route('authentik.session-status'),
            'popupUrl' => route('authentik.redirect', ['popup' => 1, 'expected_user_id' => Auth::id()]),
            'loginUrl' => route('login'),
            'logoutPath' => parse_url(route('logout'), PHP_URL_PATH) ?: '/logout',
            'expectedUserId' => Auth::id(),
            'userName' => Auth::user()->name ?? '',
            'csrfToken' => csrf_token(),
        ];
    @endphp

    <!-- Global Authentik OIDC Session Expiry & Anti-Hilang Data Modal -->
    <div id="authentik-session-guard-modal"
         class="fixed inset-0 z-[9999] hidden items-center justify-center bg-slate-900/60 backdrop-blur-sm p-4"
         role="dialog"
         aria-modal="true"
         aria-labelledby="authentik-guard-modal-title">
        <div class="w-full max-w-md bg-white rounded-2xl shadow-2xl border border-slate-200 overflow-hidden">
            <!-- Header -->
            <div class="bg-amber-50 border-b border-amber-200 px-6 py-4 flex items-start gap-3">
                <span class="text-2xl leading-none flex-shrink-0 mt-0.5">⚠️</span>
                <div>
                    <h3 id="authentik-guard-modal-title" class="text-base font-bold text-amber-950">
                        Sesi SSO Authentik Telah Berakhir
                    </h3>
                    <p id="authentik-guard-modal-subtitle" class="text-xs font-semibold text-rose-700 mt-0.5">
                        Data yang baru saja akan dikirim BELUM TERSIMPAN.
                    </p>
                </div>
            </div>

            <!-- Body -->
            <div class="px-6 py-5 space-y-4">
                <p id="authentik-guard-modal-message" class="text-sm text-slate-600 leading-relaxed">
                    Sesi login SSO Authentik Anda telah habis sebelum pengiriman data dilakukan, sehingga perubahan ini <strong>belum tersimpan</strong>. Tenang, seluruh teks dan berkas yang sudah Anda isi masih aman di halaman ini.
                </p>

                <div id="authentik-guard-error-box" class="hidden p-3 rounded-xl bg-rose-50 border border-rose-200 text-xs font-medium text-rose-700"></div>

                <div id="authentik-guard-popup-blocked" class="hidden p-3 rounded-xl bg-indigo-50 border border-indigo-200 text-xs text-indigo-900">
                    Browser memblokir jendela popup. Klik tautan berikut untuk memperbarui sesi di tab baru tanpa menutup halaman ini:
                    <a id="authentik-guard-popup-fallback-link"
                       href="{{ $authentikGuardConfig['popupUrl'] }}"
                       target="_blank"
                       rel="noopener"
                       class="underline font-bold text-indigo-700 ml-1">Buka Login Authentik ↗</a>
                </div>

                <div class="pt-1 flex flex-col gap-2">
                    <button id="authentik-guard-reauth-btn"
                            type="button"
                            class="w-full inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 disabled:opacity-60 text-white text-sm font-bold shadow-sm transition">
                        <span>🔐</span>
                        <span id="authentik-guard-reauth-label">Perbarui Sesi via Authentik &amp; Lanjutkan</span>
                    </button>

                    <div class="grid grid-cols-2 gap-2 pt-1">
                        <button id="authentik-guard-close-btn"
                                type="button"
                                class="inline-flex items-center justify-center px-3 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold transition">
                            Tutup (Salin Data Dulu)
                        </button>
                        <a id="authentik-guard-login-link"
                           href="{{ $authentikGuardConfig['loginUrl'] }}"
                           class="inline-flex items-center justify-center px-3 py-2 rounded-xl border border-slate-300 hover:bg-slate-50 text-slate-700 text-xs font-semibold transition">
                            Ke Halaman Login
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Brief Toast for Authentik Session Renewal Feedback -->
    <div id="authentik-session-guard-toast"
         class="fixed bottom-5 right-5 z-[9999] hidden max-w-sm px-4 py-3 rounded-xl bg-emerald-600 text-white text-xs font-semibold shadow-xl">
    </div>

    <script>
        (function () {
            if (window.__sipakarAuthentikGuardInitialized) {
                return;
            }
            window.__sipakarAuthentikGuardInitialized = true;

            const cfg = @json($authentikGuardConfig);
            let currentCsrfToken = cfg.csrfToken;
            let currentPopupUrl = cfg.popupUrl;
            let pendingForm = null;
            let pendingSubmitter = null;
            let isCheckingSession = false;
            let lastPassiveCheckAt = Date.now();

            const modal = document.getElementById('authentik-session-guard-modal');
            const subtitleEl = document.getElementById('authentik-guard-modal-subtitle');
            const messageEl = document.getElementById('authentik-guard-modal-message');
            const errorBox = document.getElementById('authentik-guard-error-box');
            const popupBlockedBox = document.getElementById('authentik-guard-popup-blocked');
            const popupFallbackLink = document.getElementById('authentik-guard-popup-fallback-link');
            const reauthBtn = document.getElementById('authentik-guard-reauth-btn');
            const reauthLabel = document.getElementById('authentik-guard-reauth-label');
            const closeBtn = document.getElementById('authentik-guard-close-btn');
            const loginLink = document.getElementById('authentik-guard-login-link');
            const toastEl = document.getElementById('authentik-session-guard-toast');

            function syncCsrfTokens(newToken) {
                if (!newToken) return;
                currentCsrfToken = newToken;

                const meta = document.querySelector('meta[name="csrf-token"]');
                if (meta) {
                    meta.setAttribute('content', newToken);
                }

                document.querySelectorAll('input[name="_token"]').forEach(function (input) {
                    input.value = newToken;
                });

                if (window.axios && window.axios.defaults && window.axios.defaults.headers && window.axios.defaults.headers.common) {
                    window.axios.defaults.headers.common['X-CSRF-TOKEN'] = newToken;
                }
            }

            function showToast(text) {
                if (!toastEl) return;
                toastEl.textContent = text;
                toastEl.classList.remove('hidden');
                window.setTimeout(function () {
                    toastEl.classList.add('hidden');
                }, 4000);
            }

            function showError(text) {
                if (!errorBox) return;
                if (!text) {
                    errorBox.textContent = '';
                    errorBox.classList.add('hidden');
                    return;
                }
                errorBox.textContent = text;
                errorBox.classList.remove('hidden');
            }

            function openExpiredModal(options) {
                const opts = options || {};
                const hasPendingForm = Boolean(pendingForm);

                if (opts.csrfToken) {
                    syncCsrfTokens(opts.csrfToken);
                }
                if (opts.popupUrl) {
                    currentPopupUrl = opts.popupUrl;
                    if (popupFallbackLink) popupFallbackLink.setAttribute('href', currentPopupUrl);
                }
                if (opts.loginUrl && loginLink) {
                    loginLink.setAttribute('href', opts.loginUrl);
                }

                if (subtitleEl) {
                    subtitleEl.textContent = hasPendingForm
                        ? 'Data yang baru saja akan dikirim BELUM TERSIMPAN.'
                        : 'Sesi Anda telah berakhir. Perbarui sesi sebelum menyimpan perubahan.';
                }

                if (messageEl) {
                    messageEl.innerHTML = hasPendingForm
                        ? 'Sesi login SSO Authentik Anda telah habis sebelum pengiriman data dilakukan, sehingga perubahan ini <strong>belum tersimpan</strong>. Tenang, seluruh teks dan berkas yang sudah Anda isi masih aman di halaman ini.'
                        : 'Sesi login SSO Authentik Anda di server telah berakhir. Klik tombol di bawah untuk memperbarui sesi tanpa meninggalkan halaman ini.';
                }

                if (reauthLabel) {
                    reauthLabel.textContent = hasPendingForm
                        ? 'Perbarui Sesi via Authentik & Lanjutkan'
                        : 'Perbarui Sesi via Authentik';
                }

                showError('');
                if (popupBlockedBox) popupBlockedBox.classList.add('hidden');

                if (modal) {
                    modal.classList.remove('hidden');
                    modal.classList.add('flex');
                }
            }

            function closeExpiredModal() {
                if (!modal) return;
                modal.classList.add('hidden');
                modal.classList.remove('flex');
                showError('');
                if (popupBlockedBox) popupBlockedBox.classList.add('hidden');
            }

            function submitFormNatively(form, submitter) {
                if (!form) return;
                syncCsrfTokens(currentCsrfToken);

                let tempSubmitterInput = null;
                if (submitter && submitter.name) {
                    tempSubmitterInput = document.createElement('input');
                    tempSubmitterInput.type = 'hidden';
                    tempSubmitterInput.name = submitter.name;
                    tempSubmitterInput.value = submitter.value || '';
                    form.appendChild(tempSubmitterInput);
                }

                try {
                    HTMLFormElement.prototype.submit.call(form);
                } finally {
                    if (tempSubmitterInput && tempSubmitterInput.parentNode === form) {
                        form.removeChild(tempSubmitterInput);
                    }
                }
            }

            function isMutatingGuardedForm(form) {
                if (!form || form.tagName !== 'FORM') return false;
                if (form.dataset.skipSessionGuard === 'true') return false;

                const methodAttr = (form.getAttribute('method') || 'GET').toUpperCase();
                if (methodAttr === 'GET') return false;

                const action = form.getAttribute('action') || '';
                if (action) {
                    try {
                        const resolvedPath = new URL(action, window.location.origin).pathname;
                        if (resolvedPath === cfg.logoutPath || resolvedPath.endsWith('/logout')) {
                            return false;
                        }
                    } catch (e) {
                        // Ignore malformed action URLs
                    }
                }

                return true;
            }

            async function checkSessionStatus() {
                const response = await fetch(cfg.statusUrl, {
                    method: 'GET',
                    credentials: 'same-origin',
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    cache: 'no-store',
                });

                let data = {};
                try {
                    data = await response.json();
                } catch (e) {
                    data = {};
                }

                return { ok: response.ok, status: response.status, data: data };
            }

            // Lapis 1: Intercept form mutasi (fase bubble agar confirm() & Alpine @submit.prevent berjalan terlebih dahulu)
            document.addEventListener('submit', async function (event) {
                if (event.defaultPrevented) {
                    return;
                }

                const form = event.target;
                if (!isMutatingGuardedForm(form)) {
                    return;
                }

                event.preventDefault();

                if (isCheckingSession) {
                    return;
                }

                isCheckingSession = true;
                const submitter = event.submitter || null;

                try {
                    const result = await checkSessionStatus();
                    lastPassiveCheckAt = Date.now();

                    if (result.ok && result.data && result.data.authenticated) {
                        if (result.data.csrf_token) {
                            syncCsrfTokens(result.data.csrf_token);
                        }
                        submitFormNatively(form, submitter);
                        return;
                    }

                    if (result.status === 401) {
                        pendingForm = form;
                        pendingSubmitter = submitter;
                        openExpiredModal({
                            csrfToken: result.data ? result.data.csrf_token : null,
                            popupUrl: result.data ? result.data.popup_url : cfg.popupUrl,
                            loginUrl: result.data ? result.data.login_url : cfg.loginUrl,
                        });
                        return;
                    }

                    submitFormNatively(form, submitter);
                } catch (err) {
                    submitFormNatively(form, submitter);
                } finally {
                    isCheckingSession = false;
                }
            }, false);

            // Tombol buka popup Re-Login Authentik
            if (reauthBtn) {
                reauthBtn.addEventListener('click', function () {
                    showError('');
                    if (popupBlockedBox) popupBlockedBox.classList.add('hidden');

                    const width = 560;
                    const height = 720;
                    const left = Math.max(0, Math.round((window.screen.width - width) / 2));
                    const top = Math.max(0, Math.round((window.screen.height - height) / 2));

                    const popup = window.open(
                        currentPopupUrl,
                        'sipakar_authentik_reauth',
                        'width=' + width + ',height=' + height + ',left=' + left + ',top=' + top + ',resizable=yes,scrollbars=yes'
                    );

                    if (!popup || popup.closed || typeof popup.closed === 'undefined') {
                        if (popupBlockedBox) popupBlockedBox.classList.remove('hidden');
                    } else {
                        popup.focus();
                    }
                });
            }

            // Terima hasil popup Re-Login via postMessage dengan validasi origin ketat
            window.addEventListener('message', function (event) {
                if (event.origin !== window.location.origin) {
                    return;
                }

                const data = event.data;
                if (!data || data.type !== 'AUTHENTIK_REAUTH_RESULT') {
                    return;
                }

                if (data.csrf_token) {
                    syncCsrfTokens(data.csrf_token);
                }

                if (!data.authenticated) {
                    showError(data.message || 'Pembaruan sesi SSO Authentik gagal. Silakan coba lagi.');
                    return;
                }

                if (data.same_user === false && data.redirect_url) {
                    showToast(data.message || 'Akun berbeda terdeteksi. Mengalihkan...');
                    window.location.href = data.redirect_url;
                    return;
                }

                closeExpiredModal();

                if (pendingForm) {
                    const formToResume = pendingForm;
                    const submitterToResume = pendingSubmitter;
                    pendingForm = null;
                    pendingSubmitter = null;
                    showToast('Sesi SSO Authentik diperbarui! Melanjutkan pengiriman data Anda...');
                    submitFormNatively(formToResume, submitterToResume);
                } else {
                    showToast('Sesi SSO Authentik berhasil diperbarui! Anda dapat melanjutkan pekerjaan.');
                }
            });

            if (closeBtn) {
                closeBtn.addEventListener('click', function () {
                    closeExpiredModal();
                });
            }

            // Deteksi dini ketika pengguna kembali ke tab setelah jeda minimal 60 detik
            document.addEventListener('visibilitychange', async function () {
                if (document.visibilityState !== 'visible') return;
                if (modal && !modal.classList.contains('hidden')) return;
                if ((Date.now() - lastPassiveCheckAt) < 60000) return;

                lastPassiveCheckAt = Date.now();
                try {
                    const result = await checkSessionStatus();
                    if (result.ok && result.data && result.data.csrf_token) {
                        syncCsrfTokens(result.data.csrf_token);
                    } else if (result.status === 401) {
                        pendingForm = null;
                        pendingSubmitter = null;
                        openExpiredModal({
                            csrfToken: result.data ? result.data.csrf_token : null,
                            popupUrl: result.data ? result.data.popup_url : cfg.popupUrl,
                            loginUrl: result.data ? result.data.login_url : cfg.loginUrl,
                        });
                    }
                } catch (err) {
                    // Abaikan gangguan pasif
                }
            });

            // Tangkap respons AJAX Axios 401 AUTHENTIK_SESSION_EXPIRED bila ada
            if (window.axios && window.axios.interceptors && window.axios.interceptors.response) {
                window.axios.interceptors.response.use(
                    function (response) {
                        return response;
                    },
                    function (error) {
                        const res = error && error.response;
                        if (res && res.status === 401 && res.data && res.data.code === 'AUTHENTIK_SESSION_EXPIRED') {
                            pendingForm = null;
                            pendingSubmitter = null;
                            openExpiredModal({
                                csrfToken: res.data.csrf_token || null,
                                popupUrl: res.data.popup_url || cfg.popupUrl,
                                loginUrl: res.data.login_url || cfg.loginUrl,
                            });
                        }
                        return Promise.reject(error);
                    }
                );
            }
        })();
    </script>
@endif
