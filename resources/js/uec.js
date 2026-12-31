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
    const notificationControl = document.querySelector('.uec-notification-control');
    const notificationToggle = document.getElementById('uecNotificationToggle');
    const notificationMenu = document.getElementById('uecNotificationMenu');
    const approvalToast = document.querySelector('[data-approval-toast]');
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
        closeNotificationMenu(false);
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

        closeNotificationMenu(false);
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

    function closeNotificationMenu(restoreFocus = false) {
        if (!notificationToggle || !notificationMenu || notificationMenu.hidden) {
            return;
        }

        notificationMenu.hidden = true;
        notificationToggle.setAttribute('aria-expanded', 'false');

        if (restoreFocus) {
            notificationToggle.focus();
        }
    }

    function openNotificationMenu() {
        if (!notificationToggle || !notificationMenu) {
            return;
        }

        closeAccountMenu(false);
        notificationMenu.hidden = false;
        notificationToggle.setAttribute('aria-expanded', 'true');
        notificationMenu.querySelector('button:not([disabled])')?.focus();
    }

    notificationToggle?.addEventListener('click', () => {
        if (notificationMenu?.hidden) {
            openNotificationMenu();
        } else {
            closeNotificationMenu(true);
        }
    });

    let approvalToastTimeout = null;

    function dismissApprovalToast() {
        if (approvalToastTimeout !== null) {
            window.clearTimeout(approvalToastTimeout);
            approvalToastTimeout = null;
        }

        if (approvalToast instanceof HTMLElement) {
            approvalToast.hidden = true;
        }
    }

    function scheduleApprovalToastDismissal() {
        if (approvalToast instanceof HTMLElement) {
            if (approvalToastTimeout !== null) {
                window.clearTimeout(approvalToastTimeout);
            }

            approvalToastTimeout = window.setTimeout(dismissApprovalToast, 10000);
        }
    }

    if (approvalToast instanceof HTMLElement) {
        scheduleApprovalToastDismissal();
        approvalToast.addEventListener('mouseenter', () => window.clearTimeout(approvalToastTimeout));
        approvalToast.addEventListener('mouseleave', () => {
            if (!approvalToast.matches(':focus-within')) {
                scheduleApprovalToastDismissal();
            }
        });
        approvalToast.addEventListener('focusin', () => window.clearTimeout(approvalToastTimeout));
        approvalToast.addEventListener('focusout', (event) => {
            if (!approvalToast.contains(event.relatedTarget) && !approvalToast.matches(':hover')) {
                scheduleApprovalToastDismissal();
            }
        });
        approvalToast.querySelector('[data-approval-toast-dismiss]')?.addEventListener('click', dismissApprovalToast);
    }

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

        if (!notificationMenu?.hidden && !notificationControl?.contains(event.target)) {
            closeNotificationMenu(false);
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && notificationMenu && !notificationMenu.hidden) {
            event.preventDefault();
            closeNotificationMenu(true);
            return;
        }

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

    const calendarRoot = document.querySelector('[data-uec-calendar]');

    if (calendarRoot instanceof HTMLElement) {
        const calendarElement = calendarRoot.querySelector('#uec-interactive-calendar');
        const calendarStatus = calendarRoot.querySelector('[data-calendar-status]');
        const dialog = calendarRoot.querySelector('[data-calendar-dialog]');
        const filters = Array.from(calendarRoot.querySelectorAll('[data-calendar-filter]'));
        const syncForm = calendarRoot.querySelector('[data-calendar-sync-form]');

        if (calendarElement instanceof HTMLElement && dialog instanceof HTMLDialogElement && window.FullCalendar?.Calendar) {
            const fullCalendar = new window.FullCalendar.Calendar(calendarElement, {
                timeZone: 'UTC',
                initialDate: calendarRoot.dataset.now,
                initialView: window.matchMedia('(max-width: 575px)').matches ? 'listMonth' : 'dayGridMonth',
                height: 'auto',
                nowIndicator: true,
                navLinks: true,
                dayMaxEvents: true,
                headerToolbar: {
                    left: 'prev,next today',
                    center: 'title',
                    right: 'dayGridMonth,timeGridWeek,timeGridDay,listMonth',
                },
                datesSet: (viewInfo) => {
                    calendarRoot.querySelector('.uec-calendar-shell')?.classList.toggle(
                        'uec-calendar-list-active',
                        viewInfo.view.type.startsWith('list'),
                    );
                },
                events: (fetchInfo, successCallback, failureCallback) => {
                    const query = new URLSearchParams({ start: fetchInfo.startStr, end: fetchInfo.endStr });
                    filters.forEach((filter) => {
                        if (filter instanceof HTMLSelectElement && filter.value) {
                            query.set(filter.dataset.calendarFilter, filter.value);
                        }
                    });

                    if (calendarStatus instanceof HTMLElement) {
                        calendarStatus.textContent = 'Loading calendar events.';
                    }

                    fetch(`${calendarRoot.dataset.eventsUrl}?${query.toString()}`, {
                        credentials: 'same-origin',
                        cache: 'no-store',
                        headers: { Accept: 'application/json' },
                    })
                        .then(async (response) => {
                            if (!response.ok) {
                                throw new Error('Calendar events could not be loaded.');
                            }

                            return response.json();
                        })
                        .then((events) => {
                            successCallback(events);
                            if (calendarStatus instanceof HTMLElement) {
                                calendarStatus.textContent = events.length ? `${events.length} events loaded.` : 'No events are available in this date range.';
                            }
                        })
                        .catch(() => {
                            failureCallback();
                            if (calendarStatus instanceof HTMLElement) {
                                calendarStatus.textContent = 'Calendar events could not be loaded. Please try again.';
                            }
                        });
                },
                eventClick: (info) => {
                    info.jsEvent.preventDefault();
                    const event = info.event;
                    const details = event.extendedProps;
                    const setText = (selector, value) => {
                        const element = dialog.querySelector(selector);
                        if (element) {
                            element.textContent = value || 'Not provided';
                        }
                    };

                    setText('[data-calendar-title]', event.title);
                    setText('[data-calendar-when]', `${details.startLabel} – ${details.endLabel}`);
                    setText('[data-calendar-venue]', details.venue);
                    setText('[data-calendar-state]', `${details.stateName} (${details.stateCode})`);
                    setText('[data-calendar-category]', details.category);
                    setText('[data-calendar-visibility]', details.visibility);

                    const viewLink = dialog.querySelector('[data-calendar-view]');
                    const googleLink = dialog.querySelector('[data-calendar-google-target]');
                    const icsLink = dialog.querySelector('[data-calendar-ics]');

                    if (viewLink instanceof HTMLAnchorElement) {
                        viewLink.href = details.viewUrl;
                    }
                    if (googleLink instanceof HTMLAnchorElement) {
                        googleLink.href = details.googleCalendarUrl;
                    }
                    if (icsLink instanceof HTMLAnchorElement) {
                        icsLink.href = details.icsUrl;
                    }
                    if (syncForm instanceof HTMLFormElement) {
                        syncForm.hidden = !details.syncUrl;
                        syncForm.action = details.syncUrl || '#';
                    }

                    dialog.showModal();
                },
            });

            fullCalendar.render();

            filters.forEach((filter) => filter.addEventListener('change', () => fullCalendar.refetchEvents()));
            calendarRoot.querySelector('[data-calendar-reset]')?.addEventListener('click', () => {
                filters.forEach((filter) => {
                    if (filter instanceof HTMLSelectElement) {
                        filter.value = '';
                    }
                });
                fullCalendar.refetchEvents();
            });
            dialog.querySelector('[data-calendar-close]')?.addEventListener('click', () => dialog.close());
            dialog.addEventListener('click', (event) => {
                if (event.target === dialog) {
                    dialog.close();
                }
            });
        } else if (calendarStatus instanceof HTMLElement) {
            calendarStatus.textContent = 'The calendar could not be started in this browser.';
        }
    }

    const installButton = document.querySelector('[data-pwa-install]');
    const installHelp = document.getElementById('uecPwaInstallHelp');
    const installGuidance = installHelp?.querySelector('[data-pwa-install-guidance]');
    const installCloseButton = installHelp?.querySelector('[data-pwa-install-close]');
    const isIosDevice = /iPad|iPhone|iPod/.test(navigator.userAgent)
        || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    const isStandaloneApp = window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
    let pendingInstallPrompt = null;

    const hideInstallButton = () => {
        if (installButton instanceof HTMLButtonElement) {
            installButton.hidden = true;
        }
    };

    if (installButton instanceof HTMLButtonElement && !isStandaloneApp) {
        if (isIosDevice) {
            installButton.hidden = false;

            if (installGuidance instanceof HTMLElement) {
                installGuidance.textContent = 'In Safari, tap Share, then choose Add to Home Screen to install UEC.';
            }
        }

        window.addEventListener('beforeinstallprompt', (event) => {
            event.preventDefault();
            pendingInstallPrompt = event;
            installButton.hidden = false;
        });

        installButton.addEventListener('click', async () => {
            if (pendingInstallPrompt) {
                const promptEvent = pendingInstallPrompt;
                pendingInstallPrompt = null;

                try {
                    await promptEvent.prompt();
                    await promptEvent.userChoice;
                } catch {
                    // The browser can withdraw its install prompt before it is opened.
                }

                hideInstallButton();

                return;
            }

            if (isIosDevice && installHelp instanceof HTMLDialogElement && !installHelp.open) {
                installHelp.showModal();
                installCloseButton?.focus();
            }
        });

        if (installCloseButton instanceof HTMLButtonElement && installHelp instanceof HTMLDialogElement) {
            installCloseButton.addEventListener('click', () => installHelp.close());
        }

        window.addEventListener('appinstalled', () => {
            pendingInstallPrompt = null;
            hideInstallButton();
        });
    }

    if ('serviceWorker' in navigator && window.isSecureContext) {
        navigator.serviceWorker.register('/service-worker.js', { scope: '/', updateViaCache: 'none' }).catch(() => {});
    }
});
