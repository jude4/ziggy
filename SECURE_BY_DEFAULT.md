# Secure By Default: Zero Route Exposure

## The Strategy

Instead of exposing all routes and excluding some (blocklist approach), use the `only` configuration to expose ONLY the routes you explicitly want (whitelist approach).

This is **more secure** because:
- ✅ New routes are hidden by default
- ✅ You must consciously decide what to expose
- ✅ Less risk of accidentally exposing admin/internal routes

---

## Configuration Options

### Option 1: Using `config/ziggy.php`

Create or update `config/ziggy.php`:

```php
<?php

return [
    /**
     * Routes to expose to the frontend
     * 
     * Using 'only' means ALL other routes are hidden by default
     * Only routes matching these patterns are exposed
     */
    'only' => [
        'home',
        'posts.*',           // posts.index, posts.show, posts.create, etc
        'comments.*',        // All comment routes
        'api.public.*',      // Public API endpoints
        'auth.login',
        'auth.register',
        'auth.forgot-password',
    ],
];
```

**Result:** Only 7 route groups exposed. Everything else is hidden. ✅

### Option 2: Expose Nothing (Maximum Security)

```php
<?php

return [
    'only' => [],  // No routes exposed to frontend!
];
```

**Result:** Zero routes visible to JavaScript. ✅

Then you can pass routes to frontend via API when needed:

```blade
<script>
    // Instead of Ziggy, use API endpoint
    const routes = await fetch('/api/available-routes').json();
</script>
```

### Option 3: Group-Based Exposure

```php
<?php

return [
    'groups' => [
        'public' => [
            'home',
            'posts.*',
            'comments.*',
            'auth.*',
        ],
        'admin' => [
            'admin.*',
            'users.*',
            'settings.*',
        ],
    ],
    
    'only' => 'public',  // Only expose 'public' group
];
```

**Result:** Only public routes exposed; admin routes completely hidden. ✅

---

## Real-World Example

### Your Scenario
- Public routes: home, posts, comments, auth
- Admin routes: users, settings, config
- API routes: internal only
- Payment routes: backend only

### Configuration

```php
<?php

return [
    'only' => [
        // Public UI routes
        'home',
        'posts.index',
        'posts.show',
        'comments.index',
        'comments.store',
        
        // Auth routes
        'login',
        'register',
        'logout',
        'forgot-password',
        'reset-password',
        
        // User account (authenticated users only)
        'profile.edit',
        'profile.update',
    ],
];
```

### What's Hidden
- ❌ `admin.*` - Admin panel completely hidden
- ❌ `users.*` - User management hidden
- ❌ `settings.*` - Settings hidden  
- ❌ `api.internal.*` - Internal APIs hidden
- ❌ `payments.*` - Payment processing hidden
- ❌ `cache.flush` - Cache management hidden
- ❌ `logs.view` - Logging hidden

---

## Implementation Guide

### Step 1: Create Config File

If you don't have `config/ziggy.php`, create it:

```bash
touch config/ziggy.php
```

### Step 2: Add Configuration

```php
<?php

return [
    // Start with an empty list - zero exposure by default
    'only' => [
        // Add ONLY what frontend needs
    ],
];
```

### Step 3: Register Config in ServiceProvider

Add to `config/app.php` providers (usually auto-discovered in Laravel 11+):

```php
'providers' => [
    // ...
    App\Providers\ZiggyServiceProvider::class,  // If using custom provider
],
```

### Step 4: Use Blade Directive

```blade
<!-- In your layout blade -->
<script>
    @routes
</script>
```

Ziggy will automatically respect your `only` configuration and only expose those routes.

---

## Testing Your Configuration

### Test 1: Verify Hidden Routes

```php
<?php

use Tighten\Ziggy\Ziggy;

test('admin routes are not exposed', function () {
    config(['ziggy.only' => ['posts.*']]);
    
    $ziggy = new Ziggy;
    $routes = $ziggy->toArray()['routes'];
    
    // Admin routes should NOT be in Ziggy
    expect($routes)->not->toHaveKey('admin.users');
    expect($routes)->not->toHaveKey('admin.settings');
    
    // Only posts should be exposed
    expect($routes)->toHaveKey('posts.index');
    expect($routes)->toHaveKey('posts.show');
});

test('admin routes still work in backend', function () {
    config(['ziggy.only' => ['posts.*']]);
    
    new Ziggy;
    
    // Even though hidden from frontend, backend routes work
    expect(route('admin.users'))->toContain('/admin/users');
});
```

### Test 2: Run Tests

```bash
php vendor/bin/pest tests/Unit/RouteFilteringBackendVerificationTest.php --filter "admin"
```

---

## Best Practices

### ✅ DO

```php
// 1. Start with nothing
'only' => [],

// 2. Gradually add what frontend needs
'only' => [
    'home',
    'posts.*',
],

// 3. Use wildcards for route groups
'only' => [
    'public.*',  // All public routes
    'api.*',     // All API routes
],

// 4. Be explicit about auth routes
'only' => [
    'login',
    'register',
    'logout',
    'password.request',
],
```

### ❌ DON'T

```php
// 1. Don't expose admin by accident
'only' => ['*'],  // ← Exposes everything!

// 2. Don't forget to update when adding routes
// If you add a route but don't add it to 'only', 
// it won't be exposed (which is good!)

// 3. Don't mix 'only' and 'except' at same level
// Use one or the other, not both
```

---

## Migration from "Expose All" to "Expose None"

If you currently expose all routes:

```php
// BEFORE (expose all)
// No config = all routes exposed

// AFTER (expose none by default)
config/ziggy.php:
return [
    'only' => [
        // Only add routes frontend actually uses
    ],
];
```

### Step-by-Step Migration

```php
// Phase 1: Audit
// Run frontend in dev mode with all routes
'only' => [],  // Expose nothing

// Check browser console for missing routes
// Log will show: "route('admin.users') not found"

// Phase 2: Add What's Needed
'only' => [
    'posts.index',   // Frontend calls this
    'posts.show',    // Frontend calls this
    'comments.*',    // Frontend calls these
],

// Phase 3: Verify
// All frontend functionality works
// No admin/internal routes exposed
```

---

## Security Benefits

| Aspect | Blocklist (`except`) | Whitelist (`only`) |
|--------|--------|-----------|
| **New Routes** | Exposed by default ❌ | Hidden by default ✅ |
| **Security Risk** | Higher | Lower |
| **Requires** | Remembering to exclude | Remembering to include |
| **Default Position** | Trust | Verify |

**Recommendation:** Use `only` (whitelist) for security-conscious projects.

---

## Zero-Exposure Scenarios

### Scenario 1: Frontend-Heavy App
```php
// Backend handles routes, frontend just fetches data
'only' => [],  // Don't expose any routes

// Frontend uses API instead:
fetch('/api/posts').then(...)
```

### Scenario 2: Hybrid Approach
```php
// Some routes exposed, most not
'only' => [
    'api.v1.*',     // Public API endpoints
    'docs.*',       // Documentation
],

// But admin/internal routes hidden
```

### Scenario 3: Role-Based Exposure
```php
// In your route logic, return different config based on user
'only' => auth()->check() && auth()->user()->isAdmin 
    ? ['admin.*', 'posts.*']
    : ['posts.*', 'comments.*'],
```

---

## Frequently Asked Questions

### Q: Can I expose zero routes?
**A:** Yes! Set `only: []` in config.

### Q: Will backend routes still work?
**A:** Yes! Frontend exposure doesn't affect backend routing. You can always use `route('admin.users')` in PHP.

### Q: What if frontend needs a route I forgot to expose?
**A:** You'll see an error in the browser console: `route('that.route') is not defined`. Just add it to `only`.

### Q: Can I dynamically change which routes are exposed?
**A:** Yes, you can set config in middleware based on user role.

### Q: Is this a performance benefit?
**A:** Yes! Smaller Ziggy JSON = faster load times.

---

## Example Config Files

### Minimal Public App
```php
<?php
return [
    'only' => [
        'home',
        'posts.index',
        'posts.show',
    ],
];
```

### SaaS App
```php
<?php
return [
    'only' => [
        'dashboard',
        'projects.*',
        'settings.profile',
        'logout',
    ],
];
```

### API-First App
```php
<?php
return [
    'only' => [],  // Frontend uses API, not routes
];
```

### Admin Panel
```php
<?php
return [
    'only' => [
        'admin.*',
        'users.*',
        'reports.*',
        'logout',
    ],
];
```

---

## Verification Checklist

- [ ] Create `config/ziggy.php`
- [ ] Set `only` to expose minimal routes
- [ ] Test frontend still works
- [ ] Verify admin routes are hidden (`$ curl http://localhost/admin...` returns 404 or requires auth)
- [ ] Check browser console for missing route errors
- [ ] Add missing routes to `only` as needed
- [ ] Test backend still works (all routes accessible via PHP)
- [ ] Deploy with confidence ✅

---

## Summary

**Yes, you can absolutely hide all routes by default!**

```php
// config/ziggy.php
return [
    'only' => [
        // Add ONLY what frontend needs
        'posts.*',
        'comments.*',
        'auth.*',
    ],
];
```

**Benefits:**
- ✅ Security by default
- ✅ New routes hidden automatically  
- ✅ Backend unaffected
- ✅ Smaller JavaScript payload

**Your routes are safe!** 🔒
