<div class="booking-modal auth-modal" id="auth-modal" aria-hidden="true">
    <div class="booking-modal-backdrop" data-close-auth></div>
    <section class="booking-modal-card auth-modal-card" role="dialog" aria-modal="true" aria-labelledby="auth-modal-title">
        <button class="modal-close" type="button" aria-label="Close dialog" data-close-auth>×</button>
        <a class="brand" href="landing.php"><span class="brand-logo" role="img" aria-label="PaddlePlay"></span></a>
        <span class="eyebrow" id="auth-modal-eyebrow">WELCOME BACK</span>
        <h2 id="auth-modal-title">Sign in</h2>
        <p class="auth-modal-description" id="auth-modal-description">Sign in to manage your court time.</p>
        <section class="auth-modal-panel" data-auth-panel="login">
            <div class="alert error auth-modal-error" data-auth-error hidden></div>
            <form method="post" action="login.php" class="form-stack" data-auth-form>
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                <label>Email address<span class="input-icon">✉<input type="email" name="email" required autocomplete="email" placeholder="you@example.com"></span></label>
                <label>Password<span class="input-icon">🔒<input type="password" name="password" required autocomplete="current-password" placeholder="Your password"><button class="password-toggle" type="button" aria-label="Show password" data-password-toggle><svg class="password-eye" viewBox="0 0 24 24" aria-hidden="true">
                                <path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z" />
                                <circle cx="12" cy="12" r="3" />
                            </svg><svg class="password-eye-off" viewBox="0 0 24 24" aria-hidden="true">
                                <path d="m3 3 18 18M10.6 10.6a2 2 0 0 0 2.8 2.8M9.9 5.2A10.7 10.7 0 0 1 12 5c5.5 0 9.8 4 11 7-.5 1.5-1.6 2.8-3.2 4M6.6 6.6C4.3 7.9 2.5 9.8 1 12c1 3.4 4.8 7 11 7 1.5 0 2.9-.3 4.1-.8" />
                            </svg></button></span></label>
                <div class="auth-options"><a href="mailto:support@paddleplay.local?subject=Password%20reset">Forgot password?</a></div>
                <button class="btn btn-lime btn-wide">Sign in ↗</button>
            </form>
            <p class="auth-foot">New to PaddlePlay? <a href="register.php" data-auth-modal="register">Create an account</a> · <a href="admin_login.php" data-auth-modal="admin">Admin sign in</a></p>
        </section>
        <section class="auth-modal-panel" data-auth-panel="register" hidden>
            <div class="alert error auth-modal-error" data-auth-error hidden></div>
            <form method="post" action="register.php" class="form-stack" data-auth-form>
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                <label>Full name<span class="input-icon">👤<input name="full_name" required maxlength="100" autocomplete="name" placeholder="Your full name"></span></label>
                <label>Email address<span class="input-icon">✉<input type="email" name="email" required autocomplete="email" placeholder="you@example.com"></span></label>
                <label>Password<span class="input-icon">🔒<input type="password" name="password" required minlength="8" autocomplete="new-password" placeholder="At least 8 characters"><button class="password-toggle" type="button" aria-label="Show password" data-password-toggle><svg class="password-eye" viewBox="0 0 24 24" aria-hidden="true">
                                <path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z" />
                                <circle cx="12" cy="12" r="3" />
                            </svg><svg class="password-eye-off" viewBox="0 0 24 24" aria-hidden="true">
                                <path d="m3 3 18 18M10.6 10.6a2 2 0 0 0 2.8 2.8M9.9 5.2A10.7 10.7 0 0 1 12 5c5.5 0 9.8 4 11 7-.5 1.5-1.6 2.8-3.2 4M6.6 6.6C4.3 7.9 2.5 9.8 1 12c1 3.4 4.8 7 11 7 1.5 0 2.9-.3 4.1-.8" />
                            </svg></button></span></label>
                <label>Confirm password<span class="input-icon">🔒<input type="password" name="confirm_password" required minlength="8" autocomplete="new-password" placeholder="Repeat your password"><button class="password-toggle" type="button" aria-label="Show password" data-password-toggle><svg class="password-eye" viewBox="0 0 24 24" aria-hidden="true">
                                <path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z" />
                                <circle cx="12" cy="12" r="3" />
                            </svg><svg class="password-eye-off" viewBox="0 0 24 24" aria-hidden="true">
                                <path d="m3 3 18 18M10.6 10.6a2 2 0 0 0 2.8 2.8M9.9 5.2A10.7 10.7 0 0 1 12 5c5.5 0 9.8 4 11 7-.5 1.5-1.6 2.8-3.2 4M6.6 6.6C4.3 7.9 2.5 9.8 1 12c1 3.4 4.8 7 11 7 1.5 0 2.9-.3 4.1-.8" />
                            </svg></button></span></label>
                <button class="btn btn-lime btn-wide">Create account ↗</button>
            </form>
            <p class="auth-foot">Already have an account? <a href="login.php" data-auth-modal="login">Sign in</a></p>
        </section>
        <section class="auth-modal-panel" data-auth-panel="admin" hidden>
            <div class="alert error auth-modal-error" data-auth-error hidden></div>
            <form method="post" action="admin_login.php" class="form-stack" data-auth-form>
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                <label>Administrator email<span class="input-icon">✉<input type="email" name="email" required autocomplete="username" pattern=".+@admin\.com" placeholder="name@admin.com"></span></label>
                <label>Password<span class="input-icon">🔒<input type="password" name="password" required autocomplete="current-password" placeholder="Your password"><button class="password-toggle" type="button" aria-label="Show password" data-password-toggle><svg class="password-eye" viewBox="0 0 24 24" aria-hidden="true">
                                <path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z" />
                                <circle cx="12" cy="12" r="3" />
                            </svg><svg class="password-eye-off" viewBox="0 0 24 24" aria-hidden="true">
                                <path d="m3 3 18 18M10.6 10.6a2 2 0 0 0 2.8 2.8M9.9 5.2A10.7 10.7 0 0 1 12 5c5.5 0 9.8 4 11 7-.5 1.5-1.6 2.8-3.2 4M6.6 6.6C4.3 7.9 2.5 9.8 1 12c1 3.4 4.8 7 11 7 1.5 0 2.9-.3 4.1-.8" />
                            </svg></button></span></label>
                <button class="btn btn-lime btn-wide">Open Admin Area ↗</button>
            </form>
            <p class="auth-foot">Player account? <a href="login.php" data-auth-modal="login">Player sign in</a></p>
        </section>
    </section>
</div>