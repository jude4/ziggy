# Ziggy Route Filtering: Quick Reference

## TL;DR

**Does excluding routes from Ziggy affect backend accessibility?**

**NO.** Ziggy's filters affect only the JavaScript payload sent to browsers. Backend routing remains completely unaffected.

---

## One-Page Cheat Sheet

### How It Works

```
1. Ziggy reads routes from Laravel Router (read-only)
2. Creates instance with cached routes (no filters applied yet)
3. When serializing to JSON (toArray/toJson):
   - Applies only/except/group filters
   - Returns filtered subset
   - Unfiltered cache remains untouched
4. HTML output contains only filtered routes
5. Browser JS has only filtered routes in Ziggy.routes
6. Backend routes unchanged (all still accessible)
```

### Code Locations

| What | Where | Line |
|------|-------|------|
| Route reading | `src/Ziggy.php` | 99-149 |
| Filter application | `src/Ziggy.php` | 36-96 |
| Serialization | `src/Ziggy.php` | 143-162 |
| Blade integration | `src/BladeRouteGenerator.php` | 8-43 |
| Final output | `src/Output/*.php` | See files |

### Key Method Calls

```php
// Read routes (in constructor)
$this->routes = static::$cache ??= $this->nameKeyedRoutes();
// ↑ Cached unfiltered routes

// Apply filters (in toArray, at serialization)
$this->applyFilters($this->group)->toArray()
// ↑ Filtering happens HERE only

// Output to browser (in Output classes)
(string) new Script($ziggy)
// ↑ Calls toJson → applyFilters applied
```

---

## Configuration Examples

### Hide Admin Routes

```php
// config/ziggy.php
return [
    'except' => ['admin.*'],
];
```

**Result:**
- ❌ `admin.*` routes NOT in Ziggy.routes
- ❌ Cannot call `route('admin.users')` in JS
- ✅ Can visit `/admin/users` directly
- ✅ Backend `route()` helper works
- ✅ Middleware executes

### Show Only Public Routes

```php
// config/ziggy.php
return [
    'only' => ['posts.*', 'comments.*', 'home'],
];
```

**Result:**
- ✅ Only listed routes in Ziggy.routes
- ✅ Other routes NOT in JS
- ✅ All routes still backend-accessible
- ✅ Direct URLs work for all

### Using Groups

```php
// config/ziggy.php
return [
    'groups' => [
        'public' => ['posts.*', 'comments.*'],
        'admin' => ['admin.*', 'settings.*'],
    ],
];

// In Blade:
@routes('public')    // Show public routes
@routes('admin')     // Show admin routes on admin page
```

---

## Verification Checklist

### For Filtering Working Correctly

```
✅ Check 1: Routes excluded from Ziggy.routes object
   Ziggy.routes['admin.users'] → undefined

✅ Check 2: Cannot call excluded routes in JS
   route('admin.users') → Error

✅ Check 3: Routes not in HTML Inspector
   Search source for admin.users → Not found in Ziggy object

✅ Check 4: But backend still works
   get('/admin/users').assertOk()

✅ Check 5: Laravel helper still works
   route('admin.users') → '/admin/users' (in PHP)

✅ Check 6: Direct URL still accessible
   GET /admin/users → 200 OK
```

---

## Filtering Decision Tree

```
Need to hide routes from frontend JS?
├─ YES → Use ziggy.except or ziggy.only
│  └─ Routes won't appear in Ziggy.routes
│  └─ Frontend can't use route() for them
│  └─ But backend still serves them
│
└─ For actual access control?
   └─ Use Laravel middleware or authorization
   └─ Example: ->middleware('role:admin')
   └─ This actually blocks request
```

---

## Common Questions

### Q: If I exclude admin routes, can users still access /admin/users?
**A:** YES. Excluding from Ziggy only affects the JavaScript route list, not the actual route.

### Q: Does Ziggy filtering prevent route execution?
**A:** NO. It only affects what appears in the JavaScript object. The route is still served normally.

### Q: Can backend route() helper use excluded routes?
**A:** YES. Backend helpers have access to ALL routes, regardless of Ziggy filtering.

### Q: Is hiding routes from Ziggy secure?
**A:** NO. Use it for UX and cleanliness, but not for security. Use middleware for actual protection.

### Q: Do excluded routes execute middleware?
**A:** YES. Middleware runs before route reaches Ziggy, so filtering doesn't affect it.

### Q: Can I use Ziggy filtering for API access control?
**A:** NO. That's what authentication and authorization are for.

---

## The Separation Guarantee

```
FRONTEND EXPOSURE        BACKEND ROUTING
(Ziggy controls)         (Ziggy doesn't touch)
├─ Ziggy.routes array    ├─ Route registration ✓
├─ route() JS function   ├─ Route matching ✓
└─ HTML payload          ├─ Request dispatch ✓
                         ├─ Middleware ✓
                         ├─ Controllers ✓
                         ├─ route() PHP ✓
                         └─ Direct URLs ✓
```

---

## Test Template

Verify your implementation with this test:

```php
test('excluded routes not in ziggy but backend works', function () {
    config(['ziggy.except' => ['admin.*']]);
    
    Route::get('/admin/users', fn () => 'Users')->name('admin.users');
    Route::get('/posts', fn () => 'Posts')->name('posts.index');

    // Ziggy excludes admin routes
    expect((new Ziggy)->toArray()['routes'])
        ->toHaveKey('posts.index')
        ->not->toHaveKey('admin.users');

    // Backend still works
    expect(route('admin.users'))->toContain('/admin/users');
    get('/admin/users')->assertOk();
});
```

---

## Files to Review

### Understanding the Flow

1. **Start here:** [src/Ziggy.php](src/Ziggy.php) - Lines 1-50
   - Constructor and configuration
   - See how caching works

2. **Filtering logic:** [src/Ziggy.php](src/Ziggy.php) - Lines 36-96
   - `applyFilters()` method
   - `filter()` method

3. **Serialization:** [src/Ziggy.php](src/Ziggy.php) - Lines 143-162
   - `toArray()` - WHERE filtering is called
   - `jsonSerialize()` - JSON conversion

4. **Integration:** [src/BladeRouteGenerator.php](src/BladeRouteGenerator.php)
   - How @routes directive works
   - Creates Ziggy instance and renders output

5. **Output:** [src/Output/Script.php](src/Output/Script.php)
   - Final HTML output
   - Calls `toJson()` which triggers filtering

---

## Implementation Tips

### When Setting Up Filtering

```php
// ✅ Good: Clear exclusion
'except' => ['admin.*', 'settings.*']

// ✅ Good: Clear inclusion
'only' => ['posts.*', 'comments.*', 'home']

// ❌ Avoid: Both set (both will be ignored)
'except' => ['admin.*'],
'only' => ['posts.*'],

// ✅ Good: Use groups for different contexts
'groups' => [
    'public' => ['posts.*', 'comments.*'],
    'admin' => ['admin.*', 'settings.*'],
]
```

### Using Different Filters on Different Pages

```blade
<!-- Public page -->
@routes('public')

<!-- Admin page -->
@routes('admin')

<!-- Or with config -->
@routes
```

### Programmatically Creating Instances

```php
// Create with specific group
$ziggy = new Ziggy('public');

// Create with different filter
$ziggy = new Ziggy;
$ziggy->filter(['posts.*']);

// Both respect backend routing
```

---

## Red Flags

### 🚩 If You Think...

**"I excluded these routes, so users can't access them"**
- ❌ WRONG: Routes are still accessible via URL
- ✅ Do this: Use middleware to actually block access

**"Hiding routes from Ziggy makes them secret"**
- ❌ WRONG: URLs are still in browser history, network tab, etc.
- ✅ Do this: Use proper authentication/authorization

**"Ziggy filtering affects route performance"**
- ❌ WRONG: Filtering is output-only, happens at serialization
- ✅ Good: No performance impact

**"I need to hide an API endpoint from hackers"**
- ❌ WRONG: Ziggy filtering isn't security
- ✅ Do this: Implement proper API authentication

---

## Quick Troubleshooting

### Routes Still Showing in Ziggy

**Check 1:** Config is actually set
```php
dd(config('ziggy.except'));  // Is it set?
```

**Check 2:** Syntax is correct
```php
'except' => ['admin.*']  // Correct
'exclude' => ['admin.*'] // ❌ Wrong config key
```

**Check 3:** Pattern matches route names
```php
// Route name is admin.users.index
'except' => ['admin.*']     // ✅ Matches
'except' => ['admin.users'] // ✅ Matches
'except' => ['users.*']     // ❌ Doesn't match
```

### Backend Routes Not Working

Ziggy filtering should have **zero impact** on backend. If a route stopped working:

1. It's not related to Ziggy
2. Check if route is actually registered
3. Check if middleware is blocking it
4. Check if controller exists

```php
// Test route exists
get('/admin/users')->assertOk();  // If this fails, not Ziggy's fault

// Test Laravel route helper
route('admin.users');  // If this fails, not Ziggy's fault
```

---

## Decision Matrix

| Need | Use This | How |
|------|----------|-----|
| Hide routes from JS | `ziggy.except` | `['admin.*']` |
| Show only some routes | `ziggy.only` | `['posts.*', 'home']` |
| Different routes per page | `ziggy.groups` | Group routes |
| Negative patterns | Pattern syntax | `'!admin.*'` in group |
| Block URL access | Middleware | `->middleware('auth')` |
| API authentication | Laravel Auth | Sanctum/Passport |
| Hide API endpoint | Don't (use auth) | Really, use auth |

---

## Summary

**What Ziggy filtering does:**
- Removes routes from JavaScript Ziggy object
- Prevents `route()` function from being called for them
- Reduces payload size

**What Ziggy filtering doesn't do:**
- Block URLs
- Prevent middleware
- Stop request dispatch
- Affect backend helpers
- Provide security

**Remember:** Ziggy is about **frontend cleanliness**, not **backend control**.
