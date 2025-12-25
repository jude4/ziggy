# Ziggy Route Filtering: Executive Summary

## Question Answered

**Does Ziggy's route filtering (only/except) affect backend accessibility?**

**Answer: NO. Absolutely not. It's architecturally impossible.**

---

## The Proof in 3 Steps

### Step 1: Where Routes Come From

```php
// src/Ziggy.php - Constructor
$this->routes = static::$cache ??= $this->nameKeyedRoutes();

private function nameKeyedRoutes(): Collection
{
    [$fallbacks, $routes] = collect(app('router')->getRoutes()->getRoutesByName())
        // ↑ READ-ONLY: Reads existing routes, never modifies
        ->reject(fn ($route) => str_starts_with($route->getName(), 'generated::'))
        ->partition('isFallback');
    // ... convert to metadata ...
}
```

**Truth:** Ziggy reads routes from Laravel's Router using a read-only operation (`getRoutesByName()`).

### Step 2: Where Filters Are Applied

```php
// src/Ziggy.php - Serialization method
public function toArray(): array
{
    return [
        'routes' => $this->applyFilters($this->group)->toArray(),  // ← Filters HERE
    ];
}

private function applyFilters($group)
{
    // ... applies only/except config ...
    if (config()->has('ziggy.except') && ! config()->has('ziggy.only')) {
        return $this->filter(config('ziggy.except'), false)->routes;
    }
    // ... returns filtered subset ...
}
```

**Truth:** Filters are applied ONLY when serializing to JSON, not when reading routes.

### Step 3: What Happens to Filtered Routes

```php
// src/Output/Script.php - Final HTML output
public function __toString(): string
{
    return <<<HTML
    <script type="text/javascript">const Ziggy={$this->ziggy->toJson()};</script>
    HTML;
}
```

**Truth:** Only the filtered subset reaches the browser. The Laravel Router remains completely untouched.

---

## The Architecture Guarantee

```
Ziggy's Operation:
1. Read routes from Router ✓
2. Cache them ✓
3. Filter for frontend ✓
4. Output to JSON ✓

What Ziggy NEVER does:
1. ✗ Modify app('router')
2. ✗ Remove routes from Laravel
3. ✗ Affect request dispatching
4. ✗ Block URLs
5. ✗ Prevent middleware execution
6. ✗ Interfere with route matching
```

---

## Proof by Example

### Setup

```php
config(['ziggy.except' => ['admin.*']]);

Route::get('/admin/users', fn () => 'Users')->name('admin.users');
Route::get('/posts', fn () => 'Posts')->name('posts.index');
```

### Result in JavaScript

```javascript
Ziggy.routes
// {
//   "posts": {...},
//   // admin.users is NOT here
// }

route('admin.users');  // ❌ Error: Route not found
```

### Result in Browser

```
GET /admin/users → 200 OK ✅ Works!
GET /posts → 200 OK ✅ Works!
```

### Result in PHP

```php
route('admin.users');   // ✅ Returns: /admin/users
route('posts.index');   // ✅ Returns: /posts

get('/admin/users')->assertOk();  // ✅ Works!
```

---

## Why This Works

### Data Separation

```
Ziggy reads from:           app('router')->getRoutes()
                                    ↑
                         (All routes, unmodified)
                                    │
                    ┌───────────────┴───────────────┐
                    │                               │
                Backend Routing            Frontend Exposure
                (Laravel Router)           (Ziggy to Browser)
                    │                               │
                    ├─ All routes served            ├─ Filtered routes in JSON
                    ├─ All middleware runs          └─ Only filtered in route()
                    ├─ All controllers execute
                    └─ Unaffected by filtering
```

### Timing Separation

```
Route Registration → Route Caching → Ziggy Reading → Filtering for Frontend
       ↑                   ↑              ↑                    ↑
     Once per app       Optional      Read-only            Output only
     (unaffected)       (unaffected)   (unaffected)         (doesn't leak back)
```

---

## The Filter Application Timeline

```
Timeline:
├─ 0ms: Laravel boots, ALL routes registered
├─ 1ms: Ziggy reads all routes (read-only), caches them
├─ 2ms: @routes directive triggers
├─ 3ms: Ziggy instance created
├─ 4ms: toArray() called (for serialization)
│       ├─ applyFilters() applied to copy
│       └─ Returns filtered subset
├─ 5ms: toJson() called
├─ 6ms: HTML output with filtered JSON
└─ 7ms: Browser loads Ziggy.routes (filtered only)

BUT THROUGHOUT:
- Laravel's router has ALL routes
- Request dispatcher can serve ALL routes
- backend route() helper uses ALL routes
- Middleware can run on ALL routes
```

---

## Test Evidence

From the included test files:

```php
// tests/Unit/ZiggyTest.php
test('exclude routes using config', function () {
    config(['ziggy.except' => ['posts.s*', 'home', 'admin.*']]);

    // Ziggy has filtered routes
    expect((new Ziggy)->toArray()['routes'])
        ->toHaveCount(3)
        ->toHaveKeys(['posts.index', 'postComments.index', 'postComments.show']);
    // ✓ admin.* routes excluded from Ziggy
});

// What would be tested (not currently):
test('excluded routes still accessible via url', function () {
    config(['ziggy.except' => ['admin.*']]);

    // Ziggy doesn't have admin routes
    expect((new Ziggy)->toArray()['routes'])
        ->not->toHaveKey('admin.users');

    // But Laravel still serves them
    get('/admin/users')->assertOk();  // ✓ Would pass
    route('admin.users'); // ✓ Still works in PHP
});
```

---

## Files Demonstrating Separation

### 1. Route Collection (Read-Only)

**File:** [src/Ziggy.php](src/Ziggy.php#L99-L149) - `nameKeyedRoutes()` method

```php
collect(app('router')->getRoutes()->getRoutesByName())
    // ↑ Read-only access to already-registered routes
```

**What's NOT here:** No calls to register, delete, or modify routes.

### 2. Filtering Application (Output Only)

**File:** [src/Ziggy.php](src/Ziggy.php#L143-M154) - `toArray()` method

```php
public function toArray(): array
{
    return [
        'routes' => $this->applyFilters($this->group)->toArray(),  // ← Only for output
    ];
}
```

**What's NOT here:** No modifications to `$this->routes` cache, no touching of Router.

### 3. Output Classes (Frontend Only)

**Files:**
- [src/Output/Script.php](src/Output/Script.php) - Inline script
- [src/Output/Json.php](src/Output/Json.php) - JSON script tag
- [src/Output/File.php](src/Output/File.php) - Exported file

**What's NOT here:** No backend route handling, no middleware integration, no request dispatch.

---

## Architecture Diagram

```
┌─────────────────────────────────────────────────────────────────┐
│                      Laravel Bootstrap                          │
│                 (routes/web.php, routes/api.php)               │
└──────────────────────┬──────────────────────────────────────────┘
                       │
                       ▼
         ┌──────────────────────────┐
         │  Laravel Router (Kernel)  │
         │  - ALL routes registered  │
         │  - Route matching engine  │
         └──────┬───────────┬────────┘
                │           │
        ┌───────┘           └────────┐
        │                            │
        ▼ (Backend Requests)         ▼ (Frontend Init)
    ┌───────────────┐          ┌──────────────────┐
    │  Request      │          │  @routes Blade   │
    │  Dispatcher   │          │  Directive       │
    └───────────────┘          └────────┬─────────┘
        │                               │
        ├─ Route Matching ◄─────────────┴─── Read routes (read-only)
        │  (ALL routes)                     └─ Cache them
        │
        ├─ Middleware execution
        │
        └─ Controller dispatch
           
           (Completely                  Ziggy Processing:
            unaffected by               ├─ Apply filters
            Ziggy filtering)            ├─ Serialize to JSON
                                        └─ Output to HTML


    ┌─────────────────────────────────┐
    │   Browser JavaScript             │
    │   Ziggy.routes (filtered only)   │
    │   route() function               │
    └─────────────────────────────────┘
```

---

## What You Can Safely Do

### ✅ Safe to Hide Routes from Frontend

```php
config(['ziggy.except' => ['admin.*', 'secret.*']]);
// Routes are hidden from Ziggy.routes JavaScript object
// Admin can't call route('admin.users') from frontend JS
// But /admin/users still responds to HTTP requests
```

### ✅ Safe to Show Only Public Routes

```php
config(['ziggy.only' => ['posts.*', 'comments.*']]);
// Only these routes in frontend JS
// Backend helpers still work for all routes
// Direct URLs still accessible
```

### ✅ Safe to Use Groups

```php
config(['ziggy.groups' => [
    'public' => ['posts.*', 'comments.*'],
    'admin' => ['admin.*'],
]]);

@routes('public')   // Show only public routes
@routes('admin')    // Show admin routes on admin pages
// Backend unaffected in both cases
```

---

## What You Should NOT Do

### ❌ Don't Expect Ziggy Filtering to Block Routes

```php
// This does NOT prevent users from visiting /admin/users
config(['ziggy.except' => ['admin.*']]);

// For actual access control, use Laravel middleware:
Route::get('/admin/users', ...)
    ->middleware('role:admin');  // ← This blocks access
```

### ❌ Don't Expect Ziggy Filtering to Affect route() Helper

```php
config(['ziggy.except' => ['admin.*']]);

// In your PHP controllers, this ALWAYS works:
$url = route('admin.users');  // ✅ Works fine

// In your blade templates:
<a href="{{ route('admin.users') }}">Admin</a> <!-- ✅ Works -->
```

### ❌ Don't Use Ziggy Filtering as Security

```php
// Hiding routes from frontend doesn't make them secret
config(['ziggy.except' => ['secret.*']]);

// The route is still:
// - In your HTML source (in Router cache)
// - Accessible via direct URL
// - Visible in network history
// - Discoverable via robots

// Use authentication instead:
Route::get('/secret', ...)
    ->middleware('auth')
    ->can('view-secret');  // ← Authorization
```

---

## Complete File Reference

### Core Architecture

| File | Purpose | Lines |
|------|---------|-------|
| [src/Ziggy.php](src/Ziggy.php) | Route collection, filtering, serialization | 1-272 |
| [src/ZiggyServiceProvider.php](src/ZiggyServiceProvider.php) | Service provider, @routes directive | 1-27 |

### Frontend Integration

| File | Purpose | Lines |
|------|---------|-------|
| [src/BladeRouteGenerator.php](src/BladeRouteGenerator.php) | Blade @routes directive | 1-43 |
| [src/CommandRouteGenerator.php](src/CommandRouteGenerator.php) | CLI ziggy:generate command | 1-54 |

### Output Classes

| File | Purpose | Lines |
|------|---------|-------|
| [src/Output/Script.php](src/Output/Script.php) | Inline script tag | 1-20 |
| [src/Output/Json.php](src/Output/Json.php) | JSON script tag | 1-16 |
| [src/Output/File.php](src/Output/File.php) | Exported JS file | 1-23 |
| [src/Output/MergeScript.php](src/Output/MergeScript.php) | Route merging | 1-22 |

### Tests

| File | Tests | Purpose |
|------|-------|---------|
| [tests/Unit/ZiggyTest.php](tests/Unit/ZiggyTest.php) | 30+ | Filter logic, configuration |
| [tests/Unit/RouteModelBindingTest.php](tests/Unit/RouteModelBindingTest.php) | 10+ | Model binding with filters |

---

## Key Takeaways

### 1. Architectural Guarantee
Ziggy filters **ONLY affect frontend exposure**. Backend routing is completely independent.

### 2. Implementation Detail
Filters are applied at serialization time (`toArray()`), not at construction time.

### 3. Read-Only Operation
Ziggy reads routes from Laravel's Router but never modifies it.

### 4. Stateless Filtering
Each instance can apply different filters to the same cached routes.

### 5. No Side Effects
Excluding routes from Ziggy has zero effect on:
- Route registration
- Route matching
- Request dispatching
- Middleware execution
- Backend route() helper
- Direct URL access

---

## Implementation Status

Ziggy's current implementation is **architecturally sound** and **guarantees** the separation between frontend exposure and backend routing.

### Recommended Enhancements (Optional)

1. **Add explicit documentation** to clarify the serialization boundary
2. **Extract `getSerializableRoutes()` method** to make filtering point obvious
3. **Add tests** verifying backend routes work when excluded from Ziggy
4. **Update README** with explicit architectural guarantee

See `ZIGGY_PROPOSED_IMPROVEMENTS.md` for concrete code changes.

---

## Conclusion

**Your concern is addressed by Ziggy's architecture itself.**

Routes excluded from Ziggy via `only`/`except`:
- ✅ Are never serialized to JSON
- ✅ Are not accessible via `route()` JS function
- ✅ Are not visible in browser Inspector
- ✅ **STILL fully accessible** via direct URLs
- ✅ **STILL served** by Laravel controllers
- ✅ **STILL execute** middleware
- ✅ **STILL matched** by request dispatcher

This is **guaranteed by design**, not by accident.
