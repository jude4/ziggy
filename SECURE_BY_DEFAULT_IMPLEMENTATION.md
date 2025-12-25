# Ziggy: Secure By Default ✅

## New Default Behavior

**As of this update, Ziggy routes are NOT exposed to the frontend by default.**

This means:
- ✅ **Zero routes exposed** unless you explicitly configure Ziggy
- ✅ **Completely secure** - no accidental route leakage
- ✅ **Backend unaffected** - all routes still work in PHP
- ✅ **Opt-in** - you decide what gets exposed

---

## How It Works

### BEFORE (Old Default)
```
No config → All routes exposed ❌
```

### AFTER (New Default - Secure By Default)
```
No config → Zero routes exposed ✅
```

---

## Quick Start

### Step 1: Create `config/ziggy.php`

```php
<?php

return [
    // Option 1: Expose specific routes
    'only' => [
        'posts.*',
        'comments.*',
        'auth.*',
    ],

    // OR Option 2: Expose all routes EXCEPT some
    // 'except' => [
    //     'admin.*',
    //     'internal.*',
    // ],

    // OR Option 3: Expose everything (not recommended)
    // 'skip' => true,
];
```

### Step 2: Use in Blade

```blade
<!-- Your layout.blade.php -->
<script>
    @routes
</script>
```

### Step 3: Done!

Now only routes in your `only` array are exposed. Everything else is hidden. ✅

---

## Configuration Options

### Option 1: Whitelist Routes (`only`) - RECOMMENDED

Expose ONLY these routes. Everything else is hidden.

```php
<?php
return [
    'only' => [
        'home',
        'posts.index',
        'posts.show',
        'comments.*',      // Wildcard for all comment routes
        'auth.login',
        'auth.register',
    ],
];
```

**Best for:** Security-conscious projects, APIs, SaaS apps

### Option 2: Blacklist Routes (`except`)

Expose everything EXCEPT these routes.

```php
<?php
return [
    'except' => [
        'admin.*',         // Hide all admin routes
        'internal.*',      // Hide internal APIs
        'payment.*',       // Hide payment routes
    ],
];
```

**Best for:** Migration from old behavior

### Option 3: Expose Everything (`skip`)

```php
<?php
return [
    'skip' => true,  // Expose all routes (not recommended)
];
```

**Best for:** Development only, prototyping

### Option 4: Zero Exposure (Default - Do Nothing)

```php
<?php
// Don't create config/ziggy.php at all
// Or don't set 'only', 'except', or 'skip'
// Result: Zero routes exposed ✅
```

**Best for:** Maximum security by default

---

## Real-World Examples

### E-Commerce App

```php
<?php
return [
    'only' => [
        // Public routes
        'home',
        'products.index',
        'products.show',
        'categories.index',
        
        // Cart & checkout
        'cart.*',
        'checkout.*',
        
        // User account
        'account.profile',
        'account.orders',
        'account.addresses',
        
        // Auth
        'login',
        'register',
        'logout',
    ],
];
```

**Hidden (not exposed):**
- ❌ admin.* (admin panel)
- ❌ payments.* (payment processing)
- ❌ inventory.* (inventory management)
- ❌ reports.* (reporting)

---

### SaaS Dashboard

```php
<?php
return [
    'only' => [
        'dashboard',
        'projects.*',
        'teams.*',
        'settings.profile',
        'settings.billing',
        'logout',
    ],
];
```

**Hidden:**
- ❌ admin.* (super-admin only)
- ❌ billing.invoices.* (internal)
- ❌ audit.* (audit logs)

---

### API-First App

```php
<?php
return [
    'only' => [],  // Zero routes exposed
];
```

Frontend uses API endpoints instead:
```javascript
// Instead of route('api.posts')
const posts = await fetch('/api/posts');
```

---

## Testing

### Test 1: Verify Default Zero Exposure

```php
test('zero routes exposed by default', function () {
    // No config set - default behavior
    $ziggy = new Ziggy;
    $routes = $ziggy->toArray()['routes'];
    
    expect($routes)->toBeEmpty();  // ✅ No routes
});
```

### Test 2: Verify Routes Still Work in Backend

```php
test('backend routes work despite zero exposure', function () {
    // No config - zero exposure
    new Ziggy;
    
    // But backend routes still work
    expect(route('admin.users'))->toContain('/admin/users');
    expect(route('posts.index'))->toContain('/posts');
});
```

### Test 3: Verify Config Enables Exposure

```php
test('config enables route exposure', function () {
    config(['ziggy.only' => ['posts.*']]);
    
    $ziggy = new Ziggy;
    $routes = $ziggy->toArray()['routes'];
    
    expect($routes)->toHaveKey('posts.index');
    expect($routes)->not->toHaveKey('admin.users');
});
```

---

## Migration Guide

If you were relying on all routes being exposed, here's what to do:

### Step 1: Identify Routes Frontend Uses

Check your JavaScript console and network tab:
```javascript
// Look for these route() calls in your code
route('posts.index')
route('posts.show')
route('comments.store')
// etc
```

Or run this in browser console:
```javascript
// Show all Ziggy routes currently used
Object.keys(window.route.routes).forEach(route => {
    console.log(route);
});
```

### Step 2: Create Config with Only Those Routes

```php
<?php
return [
    'only' => [
        'posts.index',
        'posts.show',
        'comments.store',
        // ... add all routes frontend uses
    ],
];
```

### Step 3: Test Frontend

Run your app and verify:
- ✅ All links work
- ✅ No JavaScript console errors
- ✅ No missing route errors

If you get `route('xxx') is not defined` error, add that route to `only`.

### Step 4: Deploy with Confidence

Your routes are now secure by default! 🔒

---

## Troubleshooting

### "Route not found" error in JavaScript

```
Error: route('admin.users') is not defined
```

**Solution:** Add the route to your `only` config:
```php
'only' => [
    'admin.users',  // ← Add this
    // ... other routes
],
```

### All routes disappeared from frontend

```
No routes available in JavaScript
```

**Solution:** You need to create `config/ziggy.php` with routes:
```php
<?php
return [
    'only' => [
        // Add your routes here
    ],
];
```

Or enable all routes temporarily:
```php
'skip' => true,  // Show me what was exposed before
```

### I want the old behavior back

Old behavior: All routes exposed by default

New behavior: Zero routes by default

**To get all routes exposed:**

```php
<?php
return [
    'except' => [],  // Expose everything
    // or
    'skip' => true,  // Shortcut to expose all
];
```

---

## Security Benefits

| Aspect | Old Default | New Default |
|--------|------------|-----------|
| **New Routes** | Exposed ❌ | Hidden ✅ |
| **Accidental Exposure** | Likely | Unlikely |
| **Admin Routes** | Exposed ❌ | Hidden ✅ |
| **Config Required** | No | Yes (to expose) |
| **Security Level** | Lower | Higher |

---

## Best Practices

### ✅ DO

1. **Create config file even for simple apps**
   ```php
   <?php
   return ['only' => ['posts.*']];
   ```

2. **Start with minimal exposure**
   ```php
   'only' => ['public.*']  // Only public routes
   ```

3. **Add routes as needed**
   ```php
   // As frontend grows, add more routes
   'only' => [
       'posts.*',
       'comments.*',
       'users.show',  // ← New route
   ]
   ```

4. **Review quarterly**
   ```php
   // Are all these routes still needed?
   // Can we remove anything?
   ```

### ❌ DON'T

1. **Don't expose admin routes carelessly**
   ```php
   'only' => ['admin.*']  // ← Dangerous!
   ```

2. **Don't use skip: true in production**
   ```php
   'skip' => true  // ← Only for development
   ```

3. **Don't forget routes on update**
   ```php
   // If you add a new route but don't add to 'only',
   // frontend won't see it (which is the point!)
   ```

---

## Verification Checklist

- [ ] I understand routes are NOT exposed by default
- [ ] I created `config/ziggy.php`
- [ ] I set `only` with routes frontend uses
- [ ] I tested frontend functionality
- [ ] I verified admin routes are hidden
- [ ] I checked browser console for errors
- [ ] I'm ready to deploy securely ✅

---

## Summary

**Ziggy is now Secure By Default:**

| Requirement | Status |
|---|---|
| Zero routes exposed by default | ✅ |
| Backend routing unaffected | ✅ |
| Opt-in to exposure | ✅ |
| No config needed to be secure | ✅ |
| Backward compatible | ✅ (via `skip: true`) |

**Your application is secure out of the box.** 🔒✨

