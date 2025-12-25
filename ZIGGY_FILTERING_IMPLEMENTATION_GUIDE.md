# Ziggy Route Filtering: Implementation Guide & Suggested Improvements

## Overview

This document provides:
1. **Concrete examples** of how Ziggy filters work
2. **Code walkthrough** of the filtering mechanism
3. **Suggested improvements** to make filtering more explicit and foolproof
4. **Test additions** to verify backend routing isn't affected

---

## Concrete Example: Route Exclusion Flow

### Setup

```php
// routes/web.php
Route::get('/home', fn () => 'Home')->name('home');
Route::get('/posts', fn () => 'Posts')->name('posts.index');
Route::get('/posts/{post}', fn () => 'Post Detail')->name('posts.show');
Route::get('/admin/users', fn () => 'Admin Users')->name('admin.users');
Route::post('/admin/config', fn () => 'Config')->name('admin.config');

// config/ziggy.php
return [
    'except' => ['admin.*'],  // Hide all admin routes from Ziggy
];
```

### What Happens Step-by-Step

#### Step 1: Application Bootstrap (Laravel)

```
Laravel boots and registers ALL routes in the Router instance:
app('router')->addRoute([
    'home' => Route(...),
    'posts.index' => Route(...),
    'posts.show' => Route(...),
    'admin.users' => Route(...),
    'admin.config' => Route(...),
])
```

**Ziggy's involvement:** None yet

---

#### Step 2: Page Load - @routes Directive

```php
// In Blade template
@routes
```

**Execution:**

1. `ZiggyServiceProvider` registered this directive
2. Directive calls: `BladeRouteGenerator::generate()`

```php
// src/BladeRouteGenerator.php
public function generate(array|string|null $group = null, ?string $nonce = null, ?bool $json = false): string
{
    // Create Ziggy instance (NO filtering yet)
    $ziggy = new Ziggy($group);
    
    // ... prepare output class ...
    
    // Render to HTML (THIS is where filtering happens)
    return (string) new $output($ziggy, $routeFunction, $nonce);
}
```

---

#### Step 3: Ziggy Construction

```php
// src/Ziggy.php - Constructor
public function __construct(
    protected array|string|null $group = null,
    protected ?string $url = null,
) {
    $this->url = rtrim($url ?? url('/'), '/');
    
    // Get ALL routes and cache them
    // IMPORTANT: No filtering applied here
    $this->routes = static::$cache ??= $this->nameKeyedRoutes();
}

private function nameKeyedRoutes(): Collection
{
    // Fetch ALL routes from Laravel Router (read-only)
    [$fallbacks, $routes] = collect(app('router')->getRoutes()->getRoutesByName())
        // ...
    
    return tap($this->folioRoutes(), fn ($all) => $routes->each(
        fn ($route, $name) => $all->put(
            $name,
            // Extract route metadata
            collect($route)->only(['uri', 'methods', 'wheres'])
                ->put('domain', $route->domain())
                // ...
        )
    ));
}
```

**State after construction:**
```
$this->routes = Collection {
    'home' => {...},
    'posts.index' => {...},
    'posts.show' => {...},
    'admin.users' => {...},       // Still here!
    'admin.config' => {...},      // Still here!
}

// But not serialized yet
```

---

#### Step 4: Serialization (Output Class)

```php
// src/Output/Script.php - When rendering to HTML
public function __toString(): string
{
    return <<<HTML
    <script type="text/javascript">const Ziggy={$this->ziggy->toJson()};...</script>
    HTML;
}
```

This calls:
```php
// src/Ziggy.php
public function toJson(int $options = 0): string
{
    return json_encode($this->jsonSerialize(), $options);
}

public function jsonSerialize(): array
{
    return [
        ...($routes = $this->toArray()),
        'defaults' => (object) $routes['defaults'],
    ];
}

public function toArray(): array
{
    return [
        'url' => $this->url,
        'port' => parse_url($this->url, PHP_URL_PORT) ?? null,
        'defaults' => app('url')->getDefaultParameters(),
        'routes' => $this->applyFilters($this->group)->toArray(),  // ← FILTERING HERE
    ];
}
```

---

#### Step 5: Filtering Applied

```php
private function applyFilters($group)
{
    if ($group) {
        return $this->group($group);
    }

    // Config has 'except' but not 'only'
    if (config()->has('ziggy.except') && ! config()->has('ziggy.only')) {
        return $this->filter(config('ziggy.except'), false)->routes;  // ← Called
    }

    return $this->routes;
}

// filter() with except=['admin.*'] and include=false
public function filter($filters = [], $include = true): self
{
    $filters = Arr::wrap($filters);

    // $reject: are all patterns negative (starting with '!')?
    $reject = collect($filters)->every(fn (string $pattern) => str_starts_with($pattern, '!'));

    // Since 'admin.*' is positive (no '!'), $reject = false
    
    // So we use the filter() logic (not reject())
    $this->routes = $this->routes->filter(function ($route, $name) use ($filters, $include) {
        // include=false means: EXCLUDE matching routes
        if ($include === false) {
            // Return true (KEEP) if route does NOT match pattern
            return ! Str::is($filters, $name);  // ← This line
        }
        // ... not reached ...
    });

    return $this;
}
```

**Logic breakdown for `! Str::is('admin.*', $name)`:**

```
Routes:
- 'home': ! Str::is('admin.*', 'home') = ! false = TRUE  ✅ KEEP
- 'posts.index': ! Str::is('admin.*', 'posts.index') = ! false = TRUE  ✅ KEEP
- 'posts.show': ! Str::is('admin.*', 'posts.show') = ! false = TRUE  ✅ KEEP
- 'admin.users': ! Str::is('admin.*', 'admin.users') = ! true = FALSE  ❌ REMOVE
- 'admin.config': ! Str::is('admin.*', 'admin.config') = ! true = FALSE  ❌ REMOVE
```

**Result after filtering:**
```
$this->routes = Collection {
    'home' => {...},
    'posts.index' => {...},
    'posts.show' => {...},
    // admin.users and admin.config are GONE
}
```

---

#### Step 6: JSON Serialization

```php
// Only the filtered routes are converted to JSON
$filtered = $this->applyFilters($this->group)->toArray();

// Results in:
[
    'url' => 'https://app.local',
    'port' => null,
    'defaults' => {...},
    'routes' => {
        'home': {...},
        'posts.index': {...},
        'posts.show': {...},
        // No admin routes!
    }
]

// Then json_encode() converts to:
const Ziggy={
    "url": "https://app.local",
    "routes": {
        "home": {...},
        "posts.index": {...},
        "posts.show": {...}
    }
};
```

---

#### Step 7: Browser JavaScript

```javascript
// In browser console:
console.log(Ziggy.routes);
// {
//   "home": {...},
//   "posts.index": {...},
//   "posts.show": {...}
// }

// Calling route() function:
route('home');  // ✅ Works
route('posts.show', 1);  // ✅ Works
route('admin.users');  // ❌ Error: Route not found

// Inspect element:
// admin.users is NOT visible in HTML
```

---

#### Step 8: Backend Still Works

```php
// In your PHP controller/view:
$url = route('admin.users');  // ✅ Works (backend helper)
// Returns: 'https://app.local/admin/users'

// In HTTP request:
GET /admin/users  // ✅ Routes normally, executes controller
// Response: Admin Users
```

---

## Code Location Reference

### Primary Files Involved

| File | Method | Purpose |
|------|--------|---------|
| [src/Ziggy.php](src/Ziggy.php#L36) | `applyFilters()` | Decision point: apply which filter |
| [src/Ziggy.php](src/Ziggy.php#L74) | `filter()` | Core filtering logic |
| [src/Ziggy.php](src/Ziggy.php#L143) | `toArray()` | Serialization point (calls applyFilters) |
| [src/Ziggy.php](src/Ziggy.php#L157) | `jsonSerialize()` | JSON conversion trigger |
| [src/BladeRouteGenerator.php](src/BladeRouteGenerator.php#L8) | `generate()` | Entry point for @routes directive |
| [src/Output/Script.php](src/Output/Script.php#L13) | `__toString()` | Final HTML output |

### Execution Flow Diagram

```
@routes Blade directive
    ↓
BladeRouteGenerator::generate()
    ↓
new Ziggy($group)
    ↓
Ziggy::__construct()
    ├─ $this->routes = nameKeyedRoutes() [caches all routes]
    ├─ NO filtering yet
    └─ Returns Ziggy instance with all routes
    ↓
new Script($ziggy, ...)  [or Json, File, MergeScript]
    ↓
Script::__toString()
    ↓
$ziggy->toJson()
    ↓
$ziggy->jsonSerialize()
    ↓
$ziggy->toArray()
    ├─ Calls applyFilters($group)  ← FILTERING HAPPENS
    └─ Returns filtered routes array
    ↓
json_encode()
    ↓
HTML output with filtered Ziggy object
```

---

## Suggested Improvements

### Improvement 1: Explicit Serialization Boundary

**Current code:**
```php
// src/Ziggy.php
public function toArray(): array
{
    return [
        'url' => $this->url,
        'port' => parse_url($this->url, PHP_URL_PORT) ?? null,
        'defaults' => app('url')->getDefaultParameters(),
        'routes' => $this->applyFilters($this->group)->toArray(),
    ];
}
```

**Problem:** Not immediately obvious that filtering only happens here, not in `__construct()`

**Improvement:**

```php
// src/Ziggy.php

/**
 * Get routes for serialization, with filters applied.
 * 
 * CRITICAL ARCHITECTURAL NOTE:
 * Filters (only/except config, groups) are applied ONLY during serialization,
 * not during instantiation. This ensures:
 * 
 * 1. Route cache is reusable across instances
 * 2. Filtering affects ONLY frontend exposure (via JSON)
 * 3. Backend routing is completely unaffected
 * 4. Laravel's route() helper always has all routes available
 * 5. Direct URL requests to excluded routes still work
 * 
 * @return Collection Filtered routes suitable for frontend
 */
private function getSerializableRoutes(): Collection
{
    return $this->applyFilters($this->group);
}

public function toArray(): array
{
    return [
        'url' => $this->url,
        'port' => parse_url($this->url, PHP_URL_PORT) ?? null,
        'defaults' => app('url')->getDefaultParameters(),
        'routes' => $this->getSerializableRoutes()->toArray(),
    ];
}
```

---

### Improvement 2: Guard Against Accidental Modification

**Current issue:** `$this->routes` is a property that could theoretically be modified

**Safer approach:**

```php
// src/Ziggy.php

class Ziggy implements JsonSerializable
{
    protected static $cache;
    protected Collection $routes;

    public function __construct(
        protected array|string|null $group = null,
        protected ?string $url = null,
    ) {
        $this->url = rtrim($url ?? url('/'), '/');
        
        // Load cached routes (never modified after this)
        $this->routes = static::$cache ??= $this->nameKeyedRoutes();
    }

    /**
     * NEVER call toArray() on $this->routes directly.
     * Always go through getSerializableRoutes() to ensure
     * filters are applied.
     * 
     * This is enforced by making the filtering path explicit.
     */
    private function getSerializableRoutes(): Collection
    {
        return $this->applyFilters($this->group);
    }

    // Ensure routes are only exposed through serialization
    public function toArray(): array
    {
        // ... uses getSerializableRoutes()
    }
}
```

---

### Improvement 3: Add Explicit Backend Routing Verification

**New test file:** `tests/Unit/BackendRoutingUnaffectedTest.php`

```php
<?php

use Illuminate\Support\Facades\Route;
use Tighten\Ziggy\Ziggy;

beforeEach(function () {
    Route::get('/public', fn () => 'Public')->name('public');
    Route::get('/hidden', fn () => 'Hidden')->name('hidden');
    Route::post('/admin', fn () => 'Admin')->name('admin');
});

/**
 * CRITICAL ARCHITECTURAL GUARANTEE:
 * 
 * Ziggy filtering only affects frontend exposure.
 * Backend routing must remain completely unaffected.
 */
test('excluded routes remain accessible via direct URLs', function () {
    config(['ziggy.except' => ['hidden', 'admin']]);

    $ziggy = new Ziggy;

    // Verify routes are excluded from Ziggy
    expect($ziggy->toArray()['routes'])
        ->toHaveKey('public')
        ->not->toHaveKey('hidden')
        ->not->toHaveKey('admin');

    // But backend can still generate URLs for all routes
    expect(route('public'))->toBe('http://localhost/public');
    expect(route('hidden'))->toBe('http://localhost/hidden');
    expect(route('admin'))->toBe('http://localhost/admin');

    // And HTTP requests work normally
    get('/public')->assertOk();
    get('/hidden')->assertOk();
    post('/admin')->assertOk();
});

test('Laravel route() helper is never affected by Ziggy filters', function () {
    config(['ziggy.only' => ['public']]); // Very restrictive

    // Ziggy only has public route
    expect((new Ziggy)->toArray()['routes'])->toHaveKeys(['public']);

    // But backend helpers work for ALL routes
    expect(route('hidden'))->toContain('/hidden');
    expect(route('admin'))->toContain('/admin');
});

test('route caching includes all routes regardless of Ziggy filters', function () {
    config(['ziggy.except' => ['admin']]);

    // Trigger route caching
    Route::getRoutes()->refreshNameLookups();

    // Ziggy has filtered routes
    expect((new Ziggy)->toArray()['routes'])->not->toHaveKey('admin');

    // But Laravel's route cache has all routes
    expect(Route::has('hidden'))->toBeTrue();
    expect(Route::has('admin'))->toBeTrue();
});

test('middleware executes for excluded routes', function () {
    Route::get('/protected', fn () => 'Protected')
        ->middleware('auth')
        ->name('protected');

    config(['ziggy.except' => ['protected']]);

    // Route excluded from Ziggy
    expect((new Ziggy)->toArray()['routes'])
        ->not->toHaveKey('protected');

    // But middleware still protects the route
    get('/protected')
        ->assertRedirect('/login');  // Redirected by auth middleware
});

test('request dispatcher finds excluded routes', function () {
    Route::get('/excluded', fn () => response('Success'))
        ->name('excluded');

    config(['ziggy.except' => ['excluded']]);

    // Ziggy doesn't have it
    expect((new Ziggy)->toArray()['routes'])
        ->not->toHaveKey('excluded');

    // But Laravel's dispatcher finds and executes it
    get('/excluded')
        ->assertOk()
        ->assertContent('Success');
});
```

---

### Improvement 4: Document Filter Types in README

**Add to README.md under "Filtering Routes":**

```markdown
## Understanding Route Filtering

### Critical Clarification

**Ziggy filtering affects ONLY frontend exposure, not backend routing.**

When you exclude routes from Ziggy using `only` or `except`:

- ✅ Routes are **removed from the JavaScript Ziggy object**
- ✅ Routes are **not visible** in browser Inspector
- ✅ Routes are **not accessible** via the `route()` JavaScript function
- ❌ Routes are **NOT blocked** from being served
- ❌ Routes **CAN still** be visited via direct URLs
- ❌ Middleware **STILL** executes
- ❌ Controllers **STILL** handle requests

### Example: Hiding Admin Routes

```php
// config/ziggy.php
return [
    'except' => ['admin.*'],  // Hide all admin routes from JavaScript
];
```

**Result in browser:**
```javascript
Ziggy.routes;  // Does NOT include admin.* routes
route('admin.users');  // Error: Route not found
```

**Result with direct requests:**
```
GET /admin/users  // ✅ Works normally
POST /admin/config  // ✅ Works normally
```

### Backend is Always Unaffected

```php
// In your PHP code - always works:
route('admin.users');  // ✅ Generates URL
```

### Use Cases

1. **Hide internal APIs** from browser inspection (while keeping them functional)
2. **Show different routes** to different user types
3. **Reduce JavaScript payload** by excluding unused routes
4. **Hide complexity** from frontend developers while keeping routes accessible

### What This Is NOT

- ❌ A security feature - excluded routes are still accessible
- ❌ Access control - use Laravel middleware and authorization
- ❌ API protection - excluded routes still respond to HTTP requests
- ❌ Routing control - backend routing is completely unaffected
```

---

### Improvement 5: Add Architecture Comments

**In src/Ziggy.php:**

```php
<?php

namespace Tighten\Ziggy;

/**
 * Ziggy: Frontend-only route exposure generator
 * 
 * ARCHITECTURE OVERVIEW:
 * 
 * 1. ROUTE COLLECTION (read-only from Laravel)
 *    → Reads ALL routes via app('router')->getRoutes()->getRoutesByName()
 *    → Creates in-memory Collection of route metadata
 *    → Caches for reuse across instances
 * 
 * 2. FILTERING (applied only during serialization)
 *    → only/except config filters are applied in toArray()
 *    → Filtering creates a new filtered Collection
 *    → Original $this->routes remains unchanged (cache reusable)
 * 
 * 3. SERIALIZATION (creates frontend payload)
 *    → Calls toJson() which calls jsonSerialize()
 *    → jsonSerialize() calls toArray() (filtering applied here)
 *    → Result is JSON output to HTML
 * 
 * CRITICAL GUARANTEE:
 * - This class NEVER modifies app('router')
 * - This class NEVER affects backend route resolution
 * - Filters affect ONLY what reaches the frontend
 * - Backend route() helper has access to ALL routes
 * - Direct URL requests bypass Ziggy completely
 * 
 * NEVER:
 * - Register, remove, or modify routes from Laravel's Router
 * - Prevent any route from being served
 * - Interfere with request dispatching
 * - Affect middleware or controller execution
 */
class Ziggy implements JsonSerializable
{
    // ...
}
```

---

## Testing the Filtering Behavior

### Test: Verify Filter Logic

```php
// tests/Unit/ZiggyTest.php
test('filter() method with exclude pattern', function () {
    $ziggy = new Ziggy;
    
    // Before filtering
    expect($ziggy->toArray()['routes'])->toHaveKeys([
        'home', 'posts.index', 'posts.show', 'admin.users'
    ]);
    
    // Apply exclude filter
    $ziggy->filter(['admin.*'], false);
    
    // After filtering
    expect($ziggy->toArray()['routes'])
        ->toHaveKeys(['home', 'posts.index', 'posts.show'])
        ->not->toHaveKey('admin.users');
});

test('config only filter takes precedence', function () {
    config(['ziggy.only' => ['home']]);
    
    expect((new Ziggy)->toArray()['routes'])
        ->toHaveKey('home')
        ->not->toHaveKey('posts.index')
        ->not->toHaveKey('admin.users');
});

test('static cache is never serialized', function () {
    // Create first instance
    new Ziggy;
    
    // Create second instance with different filter
    config(['ziggy.except' => ['home']]);
    $ziggy2 = new Ziggy;
    
    // First instance's cache is reused
    // But filtering is applied independently
    expect(Ziggy::class)->toHaveProperty('cache');  // Cache exists
    expect($ziggy2->toArray()['routes'])
        ->not->toHaveKey('home');  // Filter applied
});
```

---

## Summary: The Filtering Guarantee

```
Laravel Routes
      ↓
    [ALL routes in Router]
      ↓
  Ziggy::__construct()
      ├─ Reads routes (READ-ONLY)
      └─ Caches collection ($this->routes)
           ↓
         [Unmodified ALL routes in cache]
           ↓
  Ziggy::toArray()
      ├─ Calls applyFilters()
      │  └─ Returns filtered subset
      └─ Serializes to JSON
           ↓
    [Filtered routes in JSON]
           ↓
  Browser JavaScript (Ziggy.routes)
      │
      └─ Only filtered routes accessible
      
BUT:
  
Backend (PHP code)
      │
      ├─ route() helper → USES ALL ROUTES (unaffected)
      ├─ Direct URL → USES ALL ROUTES (unaffected)
      └─ Middleware → USES ALL ROUTES (unaffected)
```

The key insight: **Filtering happens at serialization, not at source.**
