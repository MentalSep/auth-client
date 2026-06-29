# company/auth-client

Laravel package for integrating a client application with SAC.

Use this package when the client app is Laravel. If the client app is not Laravel, integrate directly with the SAC HTTP endpoints documented in the SAC repository.

## 0. What the package does

The package provides:

- `auth.central` middleware;
- `check.permission:<permission>` middleware;
- `/auth/callback` callback route;
- `/auth/logout-central` local logout route;
- server-to-server token exchange;
- session revalidation;
- helpers for reading the authenticated SAC user.

It does not create business permissions automatically. The client app must still decide which routes/actions require which permission names.

## 1. Install

For a public GitHub package repository, add this to the client app `composer.json`:

```json
{
  "repositories": [
    {
      "type": "vcs",
      "url": "https://github.com/MentalSep/auth-client"
    }
  ]
}
```

Then install:

```bash
composer require company/auth-client:^1.0
php artisan vendor:publish --tag=sso-config
```

## 2. Register the client in SAC

In SAC:

```text
Admin > Client applications > Create
```

Register the exact callback URL:

```text
https://crm.company.internal/auth/callback
```

Copy:

- application ID;
- client secret.

## 3. Configure the client app

In the client app `.env`:

```env
SSO_AUTH_URL=https://auth.company.internal
SSO_APPLICATION_ID=1
SSO_CLIENT_SECRET=replace-with-sac-secret
SSO_CALLBACK_PATH=/auth/callback
SSO_LOGOUT_PATH=/auth/logout-central
SSO_SESSION_REVALIDATE_SECONDS=300
SSO_REQUEST_TIMEOUT_SECONDS=5
```

The client app must use HTTPS in production and a server-side Laravel session driver.

Recommended production session settings:

```env
SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
SESSION_HTTP_ONLY=true
SESSION_SAME_SITE=lax
```

Use a different session cookie name per application.

## 4. Protect routes

```php
use Illuminate\Support\Facades\Route;

Route::middleware('auth.central')->group(function () {
    Route::get('/dashboard', fn () => view('dashboard'));
});
```

When a guest opens `/dashboard`, the package:

1. saves the intended URL;
2. generates `state`;
3. redirects to SAC `/sso/authorize`;
4. validates `state` on callback;
5. exchanges the one-time token;
6. stores the SAC profile in the Laravel session;
7. returns to the intended URL.

## 5. Protect routes with permissions

```php
Route::middleware(['auth.central', 'check.permission:customers:view'])
    ->get('/customers', fn () => view('customers.index'));
```

This works only if SAC returns `customers:view` for the user in this application.

## 6. Read user, roles, and permissions

```php
use Company\AuthClient\Facades\SSOAuth;

$user = SSOAuth::user();
$roles = SSOAuth::roles();
$permissions = SSOAuth::permissions();

if (SSOAuth::can('customers:view')) {
    // allowed
}
```

The package stores these session keys:

```text
sso.user
sso.roles
sso.permissions
sso.session_grant
sso.validated_at
```

## 7. Session revalidation

Every `SSO_SESSION_REVALIDATE_SECONDS`, the package calls:

```text
POST /api/sso/session
```

If SAC returns updated roles or permissions, the package replaces the local session values.

If SAC returns invalid, unauthorized, or cannot be reached, the package clears the local SSO session and redirects the user through SAC again.

## 8. Logout

Use:

```blade
<form method="POST" action="{{ route('sso.client.logout') }}">
    @csrf
    <button type="submit">Logout</button>
</form>
```

The package invalidates the full local Laravel session, regenerates the CSRF token, then redirects to SAC logout.

## 9. Minimal integration test

After setup:

1. open a protected route while logged out;
2. confirm redirect to SAC;
3. log in;
4. confirm return to the original route;
5. protect one route with `check.permission:<permission>`;
6. confirm a user without that permission gets `403`;
7. assign the permission in SAC;
8. confirm the route works after revalidation/login;
9. log out;
10. confirm the protected route requires login again.

## 10. Troubleshooting

### Callback says invalid state

The browser lost the local client session between redirect and callback. Check client app session driver, cookie domain, HTTPS, and `APP_KEY`.

### SAC returns 403 during authorize

Check:

- callback URI exactly matches the SAC client application;
- user has an application role for that app;
- user is active and not locked;
- application is active.

### Token exchange returns 401

Check:

- `SSO_APPLICATION_ID`;
- `SSO_CLIENT_SECRET`;
- secret rotation age;
- application active status.

### User can log in but cannot access a client page

Check that the client route permission name exactly matches the permission assigned to the user's application role in SAC.
