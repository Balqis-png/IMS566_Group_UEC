@php
    $managementTabActive = old('auth_tab') === 'management' && $errors->any();
@endphp

<div
    class="modal fade uec-login-modal"
    id="uecLoginModal"
    tabindex="-1"
    aria-labelledby="uecLoginModalTitle"
    aria-hidden="true"
    data-open-on-load="{{ $managementTabActive ? 'true' : 'false' }}"
>
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="uec-login-modal-header">
                <div>
                    <div class="uec-auth-brandline">
                        <span class="uec-logo-badge">UEC</span>
                        <span>UiTM Event Calendar</span>
                    </div>
                    <h2 id="uecLoginModalTitle">Sign in to your account</h2>
                    <p>Choose the sign-in method for your account.</p>
                </div>
                <button type="button" class="uec-modal-close" data-bs-dismiss="modal" aria-label="Close login dialog">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true">
                        <path d="M18 6 6 18M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <div class="uec-auth-tabs" role="tablist" aria-label="Authentication methods">
                <button
                    type="button"
                    id="uec-tab-uitm"
                    class="uec-auth-tab {{ $managementTabActive ? '' : 'active' }}"
                    role="tab"
                    data-bs-toggle="tab"
                    data-bs-target="#uec-panel-uitm"
                    aria-controls="uec-panel-uitm"
                    aria-selected="{{ $managementTabActive ? 'false' : 'true' }}"
                    tabindex="{{ $managementTabActive ? '-1' : '0' }}"
                >UiTM Student / Staff</button>
                <button
                    type="button"
                    id="uec-tab-management"
                    class="uec-auth-tab {{ $managementTabActive ? 'active' : '' }}"
                    role="tab"
                    data-bs-toggle="tab"
                    data-bs-target="#uec-panel-management"
                    aria-controls="uec-panel-management"
                    aria-selected="{{ $managementTabActive ? 'true' : 'false' }}"
                    tabindex="{{ $managementTabActive ? '0' : '-1' }}"
                >IPRMSA / Admin</button>
            </div>

            <div class="tab-content uec-login-modal-body">
                <section
                    id="uec-panel-uitm"
                    class="tab-pane {{ $managementTabActive ? '' : 'active show' }}"
                    role="tabpanel"
                    aria-labelledby="uec-tab-uitm"
                    tabindex="0"
                >
                    <div class="uec-auth-note">
                        <strong>Verified UiTM email required</strong>
                        <p>Continue through Google using your verified <code>@student.uitm.edu.my</code> or <code>@staff.uitm.edu.my</code> account.</p>
                    </div>
                    @include('auth.partials.google-sign-in')
                </section>

                <section
                    id="uec-panel-management"
                    class="tab-pane {{ $managementTabActive ? 'active show' : '' }}"
                    role="tabpanel"
                    aria-labelledby="uec-tab-management"
                    tabindex="0"
                >
                    <div class="uec-auth-note">
                        <strong>Authorized management accounts</strong>
                        <p>For assigned IPRMSA Staff, IPRMSA Ketua Staff, and System Admin accounts.</p>
                    </div>
                    @include('auth.partials.management-login-form', ['idPrefix' => 'modal'])
                </section>
            </div>
        </div>
    </div>
</div>
