@php
    $isOidcGuardActive = Auth::check()
        && session('simrs_oidc_authenticated', false)
        && config('simrs_oidc.enabled', true)
        && config('simrs_oidc.sync_session', true);
@endphp

@if ($isOidcGuardActive)
    @php
        $oidcGuardConfig = [
            'statusUrl' => route('auth.oidc.session-status'),
            'reauthUrl' => route('auth.oidc.reauthenticate'),
            'loginUrl' => route('login'),
            'logoutPath' => parse_url(route('logout'), PHP_URL_PATH) ?: '/logout',
            'expectedUserId' => Auth::id(),
            'username' => session('simrs_login_username') ?: (Auth::user()->nip ?? ''),
            'userName' => Auth::user()->name ?? '',
            'csrfToken' => csrf_token(),
        ];
    @endphp

    <!-- Global SIMRS OIDC Session Expiry & Anti-Hilang Data Modal -->
    <div id="oidc-session-guard-modal"
         class="fixed inset-0 z-[9999] hidden items-center justify-center bg-slate-900/60 backdrop-blur-sm p-4"
         role="dialog"
         aria-modal="true"
         aria-labelledby="oidc-guard-modal-title">
        <div class="w-full max-w-md bg-white rounded-2xl shadow-2xl border border-slate-200 overflow-hidden">
            <!-- Header -->
            <div class="bg-amber-50 border-b border-amber-200 px-6 py-4 flex items-start gap-3">
                <span class="text-2xl leading-none flex-shrink-0 mt-0.5">⚠️</span>
                <div>
                    <h3 id="oidc-guard-modal-title" class="text-base font-bold text-amber-950">
                        Sesi SSO SIMRS Telah Berakhir
                    </h3>
                    <p id="oidc-guard-modal-subtitle" class="text-xs font-semibold text-rose-700 mt-0.5">
                        Data yang baru saja akan dikirim BELUM TERSIMPAN.
                    </p>
                </div>
            </div>

            <!-- Body -->
            <div class="px-6 py-5 space-y-4">
                <p id="oidc-guard-modal-message" class="text-sm text-slate-600 leading-relaxed">
                    Sesi login SSO SIMRS Anda telah habis sebelum pengiriman data dilakukan, sehingga perubahan ini <strong>belum tersimpan</strong>. Tenang, seluruh teks dan berkas yang sudah Anda isi masih aman di halaman ini.
                </p>

                <div id="oidc-guard-error-box" class="hidden p-3 rounded-xl bg-rose-50 border border-rose-200 text-xs font-medium text-rose-700"></div>

                <form id="oidc-guard-reauth-form" data-skip-session-guard="true" class="space-y-3.5">
                    <div>
                        <label for="oidc-guard-username" class="block text-xs font-semibold text-slate-700 mb-1">
                            Username SIGITA SEHATI
                        </label>
                        <input id="oidc-guard-username"
                               type="text"
                               name="username_simrs"
                               value="{{ $oidcGuardConfig['username'] }}"
                               readonly
                               class="block w-full px-3.5 py-2.5 rounded-xl bg-slate-100 border border-slate-200 text-slate-700 text-sm font-medium cursor-not-allowed focus:outline-none">
                    </div>

                    <div>
                        <label for="oidc-guard-password" class="block text-xs font-semibold text-slate-700 mb-1">
                            Masukkan Kata Sandi SIGITA SEHATI untuk Melanjutkan
                        </label>
                        <input id="oidc-guard-password"
                               type="password"
                               name="password_simrs"
                               required
                               autocomplete="current-password"
                               placeholder="••••••••"
                               class="block w-full px-3.5 py-2.5 rounded-xl bg-white border border-slate-300 text-slate-900 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500">
                    </div>

                    <div class="pt-1 flex flex-col gap-2">
                        <button id="oidc-guard-submit-btn"
                                type="submit"
                                class="w-full inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 disabled:opacity-60 text-white text-sm font-bold shadow-sm transition">
                            <span>🔐</span>
                            <span id="oidc-guard-submit-label">Perbarui Sesi &amp; Lanjutkan Kirim Data</span>
                        </button>

                        <div class="grid grid-cols-2 gap-2 pt-1">
                            <button id="oidc-guard-close-btn"
                                    type="button"
                                    class="inline-flex items-center justify-center px-3 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold transition">
                                Tutup (Salin Data Dulu)
                            </button>
                            <a id="oidc-guard-login-link"
                               href="{{ $oidcGuardConfig['loginUrl'] }}"
                               class="inline-flex items-center justify-center px-3 py-2 rounded-xl border border-slate-300 hover:bg-slate-50 text-slate-700 text-xs font-semibold transition">
                                Ke Halaman Login
                            </a>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Brief Toast for Session Renewal Feedback -->
    <div id="oidc-session-guard-toast"
         class="fixed bottom-5 right-5 z-[9999] hidden max-w-sm px-4 py-3 rounded-xl bg-emerald-600 text-white text-xs font-semibold shadow-xl">
    </div>

    <script>
        (function () {
            if (window.__sipakarOidcGuardInitialized) {
                return;
            }
            window.__sipakarOidcGuardInitialized = true;

            const cfg = @json($oidcGuardConfig);
            let currentCsrfToken = cfg.csrfToken;
            let pendingForm = null;
            let pendingSubmitter = null;
            let isCheckingSession = false;
            let lastPassiveCheckAt = Date.now();

            const modal = document.getElementById('oidc-session-guard-modal');
            const subtitleEl = document.getElementById('oidc-guard-modal-subtitle');
            const messageEl = document.getElementById('oidc-guard-modal-message');
            const errorBox = document.getElementById('oidc-guard-error-box');
            const reauthForm = document.getElementById('oidc-guard-reauth-form');
            const usernameInput = document.getElementById('oidc-guard-username');
            const passwordInput = document.getElementById('oidc-guard-password');
            const submitBtn = document.getElementById('oidc-guard-submit-btn');
            const submitLabel = document.getElementById('oidc-guard-submit-label');
            const closeBtn = document.getElementById('oidc-guard-close-btn');
            const loginLink = document.getElementById('oidc-guard-login-link');
            const toastEl = document.getElementById('oidc-session-guard-toast');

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
                        ? 'Sesi login SSO SIMRS Anda telah habis sebelum pengiriman data dilakukan, sehingga perubahan ini <strong>belum tersimpan</strong>. Tenang, seluruh teks dan berkas yang sudah Anda isi masih aman di halaman ini.'
                        : 'Sesi login SSO SIMRS Anda di server telah berakhir. Anda dapat memperbarui sesi langsung di bawah ini tanpa meninggalkan halaman.';
                }

                if (submitLabel) {
                    submitLabel.textContent = hasPendingForm
                        ? 'Perbarui Sesi & Lanjutkan Kirim Data'
                        : 'Perbarui Sesi Sekarang';
                }

                if (usernameInput && !usernameInput.value.trim()) {
                    usernameInput.removeAttribute('readonly');
                    usernameInput.classList.remove('bg-slate-100', 'cursor-not-allowed');
                    usernameInput.classList.add('bg-white');
                }

                showError('');
                if (passwordInput) {
                    passwordInput.value = '';
                }

                if (modal) {
                    modal.classList.remove('hidden');
                    modal.classList.add('flex');
                    window.setTimeout(function () {
                        if (passwordInput) passwordInput.focus();
                    }, 50);
                }
            }

            function closeExpiredModal() {
                if (!modal) return;
                modal.classList.add('hidden');
                modal.classList.remove('flex');
                showError('');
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
                        // Ignore malformed URLs and continue guarding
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

            // Lapis 1: Intercept form mutasi (bubble phase agar confirm() & Alpine @submit.prevent berjalan dulu)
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
                            loginUrl: result.data ? result.data.login_url : cfg.loginUrl,
                        });
                        return;
                    }

                    // Fallback untuk status non-401 tak terduga -> biarkan backend menangani
                    submitFormNatively(form, submitter);
                } catch (err) {
                    // Gangguan jaringan lokal browser -> lanjutkan submit normal agar error terlihat jelas
                    submitFormNatively(form, submitter);
                } finally {
                    isCheckingSession = false;
                }
            }, false);

            // Re-Login Cepat di dalam modal
            if (reauthForm) {
                reauthForm.addEventListener('submit', async function (event) {
                    event.preventDefault();
                    showError('');

                    const usernameVal = usernameInput ? usernameInput.value.trim() : '';
                    const passwordVal = passwordInput ? passwordInput.value : '';

                    if (!usernameVal || !passwordVal) {
                        showError('Username dan kata sandi SIGITA SEHATI wajib diisi.');
                        return;
                    }

                    if (submitBtn) submitBtn.disabled = true;
                    const originalText = submitLabel ? submitLabel.textContent : '';
                    if (submitLabel) submitLabel.textContent = 'Memverifikasi ke Server OIDC...';

                    try {
                        const response = await fetch(cfg.reauthUrl, {
                            method: 'POST',
                            credentials: 'same-origin',
                            headers: {
                                'Accept': 'application/json',
                                'Content-Type': 'application/json',
                                'X-Requested-With': 'XMLHttpRequest',
                                'X-CSRF-TOKEN': currentCsrfToken,
                            },
                            body: JSON.stringify({
                                username_simrs: usernameVal,
                                password_simrs: passwordVal,
                                expected_user_id: cfg.expectedUserId,
                            }),
                        });

                        let data = {};
                        try {
                            data = await response.json();
                        } catch (e) {
                            data = {};
                        }

                        if (data.csrf_token) {
                            syncCsrfTokens(data.csrf_token);
                        }

                        if (!response.ok || !data.authenticated) {
                            showError(data.message || 'Autentikasi ulang gagal. Periksa kembali kata sandi SIGITA SEHATI Anda.');
                            if (passwordInput) {
                                passwordInput.focus();
                                passwordInput.select();
                            }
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
                            showToast('Sesi SSO diperbarui! Melanjutkan pengiriman data Anda...');
                            submitFormNatively(formToResume, submitterToResume);
                        } else {
                            showToast('Sesi SSO SIMRS berhasil diperbarui! Anda dapat melanjutkan pekerjaan.');
                        }
                    } catch (err) {
                        showError('Tidak dapat terhubung ke server untuk memperbarui sesi. Silakan coba lagi.');
                    } finally {
                        if (submitBtn) submitBtn.disabled = false;
                        if (submitLabel && originalText) submitLabel.textContent = originalText;
                    }
                });
            }

            if (closeBtn) {
                closeBtn.addEventListener('click', function () {
                    closeExpiredModal();
                });
            }

            // Deteksi dini ketika user kembali ke tab setelah idle minimal 60 detik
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
                            loginUrl: result.data ? result.data.login_url : cfg.loginUrl,
                        });
                    }
                } catch (err) {
                    // Abaikan gangguan pasif agar tidak mengganggu pengguna
                }
            });

            // Tangkap respons AJAX Axios 401 OIDC_SESSION_EXPIRED bila ada
            if (window.axios && window.axios.interceptors && window.axios.interceptors.response) {
                window.axios.interceptors.response.use(
                    function (response) {
                        return response;
                    },
                    function (error) {
                        const res = error && error.response;
                        if (res && res.status === 401 && res.data && res.data.code === 'OIDC_SESSION_EXPIRED') {
                            pendingForm = null;
                            pendingSubmitter = null;
                            openExpiredModal({
                                csrfToken: res.data.csrf_token || null,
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
