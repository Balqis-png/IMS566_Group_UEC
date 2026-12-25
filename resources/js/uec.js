document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-confirm-delete], [data-confirm-action]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            if (!window.confirm(form.dataset.confirmMessage || 'Delete this event?')) {
                event.preventDefault();
            }
        });
    });

    document.querySelectorAll('[data-print-ticket]').forEach((button) => {
        button.addEventListener('click', () => window.print());
    });

    const ticketQr = document.querySelector('[data-ticket-qr]');

    if (ticketQr instanceof HTMLElement) {
        const payload = ticketQr.dataset.qrPayload;

        if (payload) {
            Promise.all([import('@zxing/browser'), import('@zxing/library')])
                .then(([{ BrowserQRCodeSvgWriter }, { EncodeHintType, QRCodeDecoderErrorCorrectionLevel }]) => {
                    const hints = new Map();
                    hints.set(EncodeHintType.ERROR_CORRECTION, QRCodeDecoderErrorCorrectionLevel.H);
                    hints.set(EncodeHintType.MARGIN, 4);

                    const qr = new BrowserQRCodeSvgWriter().write(payload, 320, 320, hints);
                    qr.setAttribute('role', 'img');
                    qr.setAttribute('aria-label', 'Scannable UEC ticket credential');
                    ticketQr.replaceChildren(qr);
                })
                .catch(() => {
                    ticketQr.textContent = 'The QR code could not be displayed. Refresh the page or use the printed ticket code with an organizer.';
                });
        }
    }

    const scanner = document.querySelector('[data-qr-scanner]');

    if (scanner instanceof HTMLElement) {
        const video = scanner.querySelector('[data-scanner-video]');
        const placeholder = scanner.querySelector('[data-scanner-placeholder]');
        const feedback = scanner.querySelector('[data-scanner-feedback]');
        const startButton = scanner.querySelector('[data-scanner-start]');
        const stopButton = scanner.querySelector('[data-scanner-stop]');
        let controls = null;
        let scanPending = false;

        const stopCamera = () => {
            controls?.stop();
            controls = null;

            if (video instanceof HTMLVideoElement && video.srcObject instanceof MediaStream) {
                video.srcObject.getTracks().forEach((track) => track.stop());
                video.srcObject = null;
                video.hidden = true;
            }

            if (placeholder instanceof HTMLElement) {
                placeholder.hidden = false;
            }

            if (stopButton instanceof HTMLButtonElement) {
                stopButton.hidden = true;
            }
        };

        if (startButton instanceof HTMLButtonElement && video instanceof HTMLVideoElement) {
            startButton.addEventListener('click', async () => {
                if (scanPending || startButton.disabled) {
                    return;
                }

                if (!navigator.mediaDevices?.getUserMedia) {
                    if (feedback instanceof HTMLElement) {
                        feedback.textContent = 'Camera scanning is unavailable in this browser. Use Manual Check-In List.';
                    }

                    return;
                }

                startButton.disabled = true;

                if (feedback instanceof HTMLElement) {
                    feedback.textContent = 'Requesting camera access…';
                }

                try {
                    const { BrowserQRCodeReader } = await import('@zxing/browser');
                    const reader = new BrowserQRCodeReader();
                    video.hidden = false;

                    if (placeholder instanceof HTMLElement) {
                        placeholder.hidden = true;
                    }

                    const pendingControls = await reader.decodeFromVideoDevice(undefined, video, (result) => {
                        if (!result || scanPending) {
                            return;
                        }

                        scanPending = true;
                        controls?.stop();

                        if (feedback instanceof HTMLElement) {
                            feedback.textContent = 'Ticket detected. Checking it with UEC…';
                        }

                        fetch(scanner.dataset.checkinUrl, {
                            method: 'POST',
                            credentials: 'same-origin',
                            cache: 'no-store',
                            headers: {
                                'Accept': 'application/json',
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': scanner.dataset.csrf,
                            },
                            body: JSON.stringify({ qr_payload: result.getText() }),
                        })
                            .then(async (response) => {
                                const body = await response.json();

                                if (feedback instanceof HTMLElement) {
                                    feedback.textContent = body.message || 'The ticket could not be checked in.';
                                }

                                if (feedback instanceof HTMLElement) {
                                    feedback.dataset.result = body.status || 'error';
                                }
                            })
                            .catch(() => {
                                if (feedback instanceof HTMLElement) {
                                    feedback.textContent = 'The check-in request could not be completed. Please try again.';
                                }
                            })
                            .finally(() => {
                                scanPending = false;
                                stopCamera();
                                startButton.disabled = false;
                            });
                    });

                    controls = pendingControls;
                    if (scanPending) {
                        controls.stop();
                    } else {
                        if (stopButton instanceof HTMLButtonElement) {
                            stopButton.hidden = false;
                        }

                        if (feedback instanceof HTMLElement) {
                            feedback.textContent = 'Camera is ready. Hold a UEC ticket QR code inside the frame.';
                        }
                    }
                } catch {
                    stopCamera();
                    startButton.disabled = false;

                    if (feedback instanceof HTMLElement) {
                        feedback.textContent = 'Camera access was denied or no usable camera was found. Use Manual Check-In List.';
                    }
                }
            });
        }

        stopButton?.addEventListener('click', () => {
            stopCamera();

            if (startButton instanceof HTMLButtonElement) {
                startButton.disabled = false;
            }

            if (feedback instanceof HTMLElement) {
                feedback.textContent = 'Camera stopped.';
            }
        });

        window.addEventListener('pagehide', stopCamera, { once: true });
        document.addEventListener('visibilitychange', () => {
            if (document.hidden) {
                stopCamera();

                if (startButton instanceof HTMLButtonElement) {
                    startButton.disabled = false;
                }
            }
        });
    }

    const html = document.documentElement;
    const themeToggleButtons = document.querySelectorAll('[data-theme-toggle]');
    const drawer = document.getElementById('uecDrawer');
    const overlay = document.getElementById('uecDrawerOverlay');
    const openButton = document.getElementById('uecMenuOpen');
    const closeButton = document.getElementById('uecMenuClose');
    const accountToggle = document.getElementById('uecAccountToggle');
    const accountMenu = document.getElementById('uecAccountMenu');
    const loginModalElement = document.getElementById('uecLoginModal');
    const loginModalInstance = loginModalElement && window.bootstrap?.Modal
        ? window.bootstrap.Modal.getOrCreateInstance(loginModalElement, { backdrop: true, keyboard: true, focus: true })
        : null;
    const loginModalTriggers = document.querySelectorAll('[data-login-modal-trigger]');
    const focusableSelector = 'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';
    let drawerReturnFocus = null;
    let loginModalReturnFocus = null;
    let previousBodyOverflow = '';

    const readSavedTheme = () => {
        try {
            return window.localStorage.getItem('uec-theme');
        } catch (_error) {
            return null;
        }
    };

    const saveTheme = (theme) => {
        try {
            window.localStorage.setItem('uec-theme', theme);
        } catch (_error) {
            // Theme switching remains available when browser storage is disabled.
        }
    };

    function updateThemeControls(theme) {
        const isDark = theme === 'dark';

        themeToggleButtons.forEach((button) => {
            button.setAttribute('aria-label', isDark ? 'Switch to light mode' : 'Switch to dark mode');
            button.setAttribute('aria-pressed', String(isDark));
            button.title = isDark ? 'Switch to light mode' : 'Switch to dark mode';
            const icon = button.querySelector('[aria-hidden="true"]');

            if (icon) {
                icon.textContent = isDark ? '☀️' : '🌙';
            }
        });
    }

    const savedTheme = readSavedTheme() === 'dark' ? 'dark' : 'light';
    html.setAttribute('data-theme', savedTheme);
    updateThemeControls(savedTheme);

    themeToggleButtons.forEach((button) => {
        button.addEventListener('click', () => {
            const nextTheme = html.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
            html.setAttribute('data-theme', nextTheme);
            saveTheme(nextTheme);
            updateThemeControls(nextTheme);
        });
    });

    function openDrawer() {
        if (!drawer || !overlay || drawer.classList.contains('active')) {
            return;
        }

        closeAccountMenu(false);
        drawerReturnFocus = document.activeElement;
        previousBodyOverflow = document.body.style.overflow;
        drawer.inert = false;
        drawer.setAttribute('aria-hidden', 'false');
        drawer.classList.add('active');
        overlay.classList.add('active');
        document.body.style.overflow = 'hidden';
        openButton?.setAttribute('aria-expanded', 'true');
        closeButton?.focus();
    }

    function closeDrawer(restoreFocus = true) {
        if (!drawer || !overlay || !drawer.classList.contains('active')) {
            return;
        }

        drawer.classList.remove('active');
        overlay.classList.remove('active');
        drawer.setAttribute('aria-hidden', 'true');
        drawer.inert = true;
        document.body.style.overflow = previousBodyOverflow;
        openButton?.setAttribute('aria-expanded', 'false');

        if (restoreFocus && drawerReturnFocus instanceof HTMLElement) {
            drawerReturnFocus.focus();
        }

        drawerReturnFocus = null;
    }

    openButton?.addEventListener('click', openDrawer);
    closeButton?.addEventListener('click', () => closeDrawer());
    overlay?.addEventListener('click', () => closeDrawer());

    drawer?.querySelectorAll('a[href]').forEach((link) => {
        if (!link.hasAttribute('data-login-modal-trigger')) {
            link.addEventListener('click', () => closeDrawer());
        }
    });

    function closeAccountMenu(restoreFocus = false) {
        if (!accountToggle || !accountMenu || accountMenu.hidden) {
            return;
        }

        accountMenu.hidden = true;
        accountToggle.setAttribute('aria-expanded', 'false');

        if (restoreFocus) {
            accountToggle.focus();
        }
    }

    function openAccountMenu() {
        if (!accountToggle || !accountMenu) {
            return;
        }

        accountMenu.hidden = false;
        accountToggle.setAttribute('aria-expanded', 'true');
        accountMenu.querySelector('a[href], button:not([disabled])')?.focus();
    }

    accountToggle?.addEventListener('click', () => {
        if (accountMenu?.hidden) {
            openAccountMenu();
        } else {
            closeAccountMenu(true);
        }
    });

    function openLoginModal(trigger) {
        if (!loginModalElement || !loginModalInstance) {
            return false;
        }

        loginModalReturnFocus = drawer?.contains(trigger) ? openButton : trigger;

        if (drawer?.classList.contains('active')) {
            closeDrawer(false);
        }

        loginModalInstance.show();

        return true;
    }

    loginModalTriggers.forEach((trigger) => {
        trigger.addEventListener('click', (event) => {
            if (openLoginModal(trigger)) {
                event.preventDefault();
            }
        });
    });

    loginModalElement?.addEventListener('hidden.bs.modal', () => {
        const focusTarget = loginModalReturnFocus;
        loginModalReturnFocus = null;

        if (focusTarget instanceof HTMLElement && focusTarget.isConnected) {
            focusTarget.focus();
        }
    });

    if (loginModalElement?.dataset.openOnLoad === 'true') {
        loginModalInstance?.show();
    }

    document.querySelectorAll('[data-password-toggle]').forEach((button) => {
        button.addEventListener('click', () => {
            const input = document.getElementById(button.dataset.passwordInput);

            if (!(input instanceof HTMLInputElement)) {
                return;
            }

            const isVisible = input.type === 'text';
            input.type = isVisible ? 'password' : 'text';
            button.setAttribute('aria-label', isVisible ? 'Show password' : 'Hide password');
            button.setAttribute('aria-pressed', String(!isVisible));
            button.textContent = isVisible ? 'Show' : 'Hide';
        });
    });

    document.addEventListener('click', (event) => {
        if (!accountMenu?.hidden && !accountMenu?.contains(event.target) && !accountToggle?.contains(event.target)) {
            closeAccountMenu(false);
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && accountMenu && !accountMenu.hidden) {
            event.preventDefault();
            closeAccountMenu(true);
        }
    });

    document.querySelectorAll('[data-avatar-image]').forEach((image) => {
        const showFallback = () => {
            image.hidden = true;
            image.nextElementSibling?.removeAttribute('hidden');
        };

        image.addEventListener('error', showFallback, { once: true });

        if (image.complete && image.naturalWidth === 0) {
            showFallback();
        }
    });

    const posterInput = document.getElementById('poster');
    const posterPreviewContainer = document.querySelector('[data-poster-preview-container]');
    const posterPreview = document.querySelector('[data-poster-preview]');
    const posterRemoveButton = document.querySelector('[data-poster-remove]');
    const posterStatus = document.getElementById('posterStatus');
    const visibilityInput = document.getElementById('visibility');
    const registrationSettings = document.querySelector('[data-registration-settings]');
    const branchOnlyNotice = document.querySelector('[data-branch-only-notice]');
    let posterPreviewUrl = null;

    function clearPosterSelection() {
        if (posterPreviewUrl) {
            URL.revokeObjectURL(posterPreviewUrl);
            posterPreviewUrl = null;
        }

        if (posterInput) {
            posterInput.value = '';
        }

        if (posterPreview) {
            posterPreview.removeAttribute('src');
        }

        if (posterPreviewContainer) {
            posterPreviewContainer.hidden = true;
        }

        if (posterStatus) {
            posterStatus.textContent = 'No poster selected.';
        }
    }

    posterInput?.addEventListener('change', () => {
        const selectedFile = posterInput.files?.[0];

        if (!selectedFile || !posterPreview || !posterPreviewContainer) {
            clearPosterSelection();
            return;
        }

        if (posterPreviewUrl) {
            URL.revokeObjectURL(posterPreviewUrl);
        }

        posterPreviewUrl = URL.createObjectURL(selectedFile);
        posterPreview.src = posterPreviewUrl;
        posterPreviewContainer.hidden = false;

        if (posterStatus) {
            posterStatus.textContent = `Selected poster: ${selectedFile.name}`;
        }
    });

    posterRemoveButton?.addEventListener('click', clearPosterSelection);

    function updateRegistrationVisibility(clearBranchOnlyValues) {
        if (!visibilityInput || !registrationSettings || !branchOnlyNotice) {
            return;
        }

        const isBranchOnly = visibilityInput.value === 'branch_only';
        const hasRegistrationErrors = registrationSettings.querySelector('.is-invalid');
        registrationSettings.hidden = isBranchOnly && !hasRegistrationErrors;
        branchOnlyNotice.hidden = !isBranchOnly;

        if (isBranchOnly && clearBranchOnlyValues) {
            registrationSettings.querySelectorAll('input').forEach((input) => {
                input.value = '';
            });
        }
    }

    visibilityInput?.addEventListener('change', () => updateRegistrationVisibility(true));
    updateRegistrationVisibility(false);

    document.addEventListener('keydown', (event) => {
        if (!drawer?.classList.contains('active')) {
            return;
        }

        if (event.key === 'Escape') {
            event.preventDefault();
            closeDrawer();
            return;
        }

        if (event.key !== 'Tab') {
            return;
        }

        const focusableElements = Array.from(drawer.querySelectorAll(focusableSelector))
            .filter((element) => element.getClientRects().length > 0);
        const firstElement = focusableElements[0];
        const lastElement = focusableElements[focusableElements.length - 1];

        if (!firstElement || !lastElement) {
            event.preventDefault();
            drawer.focus();
            return;
        }

        if (event.shiftKey && (document.activeElement === firstElement || !drawer.contains(document.activeElement))) {
            event.preventDefault();
            lastElement.focus();
        } else if (!event.shiftKey && (document.activeElement === lastElement || !drawer.contains(document.activeElement))) {
            event.preventDefault();
            firstElement.focus();
        }
    });
});
