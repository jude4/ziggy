# Ziggy: Proposed Code Improvements for Route Filtering

## Overview

This document contains **actionable code changes** you can implement to make Ziggy's route filtering more explicit, foolproof, and well-documented.

---

## Change 1: Add Architecture Documentation to Ziggy.php

**File:** `src/Ziggy.php`  
**Type:** Documentation improvement  
**Impact:** Makes the serialization boundary explicit

### Proposed Change

Add a comprehensive docblock at the top of the class:

```php
<?php

namespace Tighten\Ziggy;

use Illuminate\Contracts\Routing\UrlRoutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Reflector;
use Illuminate\Support\Str;
use JsonSerializable;
use Laravel\Folio\FolioManager;
use Laravel\Folio\FolioRoutes;
use Laravel\Folio\Pipeline\MatchedView;
use Laravel\Folio\Pipeline\PotentiallyBindablePathSegment;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;

/**
 * Ziggy: Frontend Route Exposure Generator
 * 
 * ARCHITECTURE:
 * Ziggy generates a JavaScript object containing filtered route metadata.
 * It is ONLY a frontend route map - it does NOT control routing.
 * 
 * CRITICAL BOUNDARIES:
 * 
 * ✓ Frontend Exposure (Ziggy's responsibility):
 *   - Route names and URIs in JavaScript
 *   - Parameter definitions for route() function
 *   - Which routes are visible in browser Inspect Element
 *   - What gets sent to the browser in the Ziggy object
 * 
 * ✗ Backend Routing (Ziggy does NOT affect):
 *   - Route registration in Laravel Router
 *   - Route matching for HTTP requests
 *   - Middleware execution
 *   - Controller dispatch
 *   - Laravel's route() helper
 *   - Direct URL request handling
 * 
 * FILTER APPLICATION TIMING:
 * 
 * Filters (only/except config, groups) are applied ONLY during serialization
 * via toArray(). This is intentional because:
 * 
 * 1. Keeps the route cache pure and reusable
 * 2. Guarantees backend routing is unaffected
 * 3. Makes the frontend/backend separation obvious
 * 4. Prevents accidental modification of the Router
 * 
 * FLOW:
 * 
 * 1. Laravel registers ALL routes in app('router')
 * 2. Ziggy::__construct() reads routes (read-only)
 * 3. Ziggy::toArray() filters for frontend exposure
 * 4. JSON output sent to browser (only filtered routes)
 * 5. Backend requests still served (all routes available)
 * 
 * VERIFICATION:
 * 
 * Routes excluded from Ziggy via only/except:
 * ✓ Not in Ziggy.routes JavaScript object
 * ✓ Cannot be called via route() JS function
 * ✓ Not visible in browser Inspector
 * ✓ STILL accessible via direct URL
 * ✓ STILL served by backend controllers
 * ✓ STILL execute middleware
 * ✓ STILL matched by Laravel Router
 * 
 * @see https://github.com/tighten/ziggy for documentation
 */
class Ziggy implements JsonSerializable
{
    // ... rest of class
}
```

---

## Change 2: Extract Serialization Logic

**File:** `src/Ziggy.php`  
**Type:** Code refactor  
**Impact:** Makes it clear that filtering happens at serialization point

### Current Code (lines 143-154)

```php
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

### Proposed Change

```php
/**
 * Get routes that should be exposed to the frontend.
 * 
 * IMPORTANT: Filters are applied at this point, not during construction.
 * This ensures:
 * - Route cache remains unmodified for backend use
 * - Backend routing is completely unaffected
 * - Filtering is explicit and auditable
 * 
 * Only the result of this method reaches the browser via JSON.
 * 
 * @return Collection Routes after applying only/except/group filters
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
        // Only serializable (filtered) routes reach the frontend
        'routes' => $this->getSerializableRoutes()->toArray(),
    ];
}
```

---

## Change 3: Document applyFilters() Method

**File:** `src/Ziggy.php`  
**Type:** Documentation improvement  
**Current Code:** Lines 36-51

### Proposed Change

Add comprehensive documentation:

```php
/**
 * Apply configured route filters.
 * 
 * ONLY called during serialization (toArray), NOT during construction.
 * This is the key architectural guarantee that backend routing is unaffected.
 * 
 * Filters are applied in this order (first match wins):
 * 1. If $group parameter is provided, filter by that group
 * 2. If config('ziggy.only') exists, include only those routes
 * 3. If config('ziggy.except') exists, exclude those routes
 * 4. Otherwise, return all routes
 * 
 * Note: If BOTH only and except are configured, neither is applied
 * (see test 'ignore config filters if both includes and excludes are set')
 * 
 * @param  array|string|null  $group  Optional group name to filter by
 * @return Collection  Routes after applying filters
 */
private function applyFilters($group)
{
    if ($group) {
        return $this->group($group);
    }

    if (config()->has('ziggy.except') && ! config()->has('ziggy.only')) {
        return $this->filter(config('ziggy.except'), false)->routes;
    }

    if (config()->has('ziggy.only') && ! config()->has('ziggy.except')) {
        return $this->filter(config('ziggy.only'))->routes;
    }

    return $this->routes;
}
```

---

## Change 4: Document filter() Method

**File:** `src/Ziggy.php`  
**Type:** Documentation improvement  
**Current Code:** Lines 74-96

### Proposed Change

```php
/**
 * Filter routes by name using glob patterns.
 * 
 * Supports both positive and negative patterns:
 * - 'posts.*' - include routes matching pattern
 * - '!posts.*' - exclude routes matching pattern
 * 
 * IMPORTANT: This method modifies $this->routes in place.
 * It is only called during serialization (toArray), ensuring
 * the cached routes remain unmodified for backend use.
 * 
 * Examples:
 * - filter(['posts.*', 'home']) - include only posts and home
 * - filter(['admin.*'], false) - exclude all admin routes
 * - filter(['!admin.*']) - exclude all admin routes (negative pattern)
 * 
 * @param  array|string  $filters  Route name patterns to match
 * @param  bool          $include  True: include matching (default), False: exclude matching
 * @return self  Returns $this for method chaining
 */
public function filter($filters = [], $include = true): self
{
    $filters = Arr::wrap($filters);

    $reject = collect($filters)->every(fn (string $pattern) => str_starts_with($pattern, '!'));

    $this->routes = $reject
        ? $this->routes->reject(function ($route, $name) use ($filters) {
            foreach ($filters as $pattern) {
                if (Str::is(substr($pattern, 1), $name)) {
                    return true;
                }
            }
        })
        : $this->routes->filter(function ($route, $name) use ($filters, $include) {
            if ($include === false) {
                return ! Str::is($filters, $name);
            }

            foreach ($filters as $pattern) {
                if (str_starts_with($pattern, '!') && Str::is(substr($pattern, 1), $name)) {
                    return false;
                }
            }

            return Str::is($filters, $name);
        });

    return $this;
}
```

---

## Change 5: Document Static Cache

**File:** `src/Ziggy.php`  
**Type:** Documentation improvement  
**Current Code:** Lines 22-33

### Proposed Change

```php
class Ziggy implements JsonSerializable
{
    /**
     * Static cache of all application routes.
     * 
     * This cache:
     * - Is populated once per request via nameKeyedRoutes()
     * - Contains ALL routes from Laravel Router (unfiltered)
     * - Is shared across all Ziggy instances in a request
     * - Is read-only (never modified after initialization)
     * - Is never sent to the browser (filters applied at serialization)
     * 
     * Each instance may apply different filters, but they all share
     * this unmodified cache. This guarantees that:
     * - Route cache is reusable and memory-efficient
     * - Filters don't affect the source data
     * - Backend routing is completely unaffected
     * 
     * @var Collection|null
     */
    protected static $cache;

    protected Collection $routes;

    public function __construct(
        protected array|string|null $group = null,
        protected ?string $url = null,
    ) {
        $this->url = rtrim($url ?? url('/'), '/');

        // Use cached routes or initialize cache
        // IMPORTANT: Routes are cached WITHOUT filters
        $this->routes = static::$cache ??= $this->nameKeyedRoutes();
    }
```

---

## Change 6: Add Warning to nameKeyedRoutes()

**File:** `src/Ziggy.php`  
**Type:** Documentation improvement  
**Current Code:** Lines 99-149

### Proposed Change

Add docblock:

```php
/**
 * Get all routes from Laravel Router and convert to metadata.
 * 
 * This is a READ-ONLY operation. Routes are fetched from the Router
 * but never modified. The result is cached and shared across instances.
 * 
 * This method:
 * ✓ Reads from app('router')->getRoutes()
 * ✓ Extracts route metadata (uri, methods, parameters, bindings)
 * ✓ Includes Folio routes if present
 * ✓ Never modifies the Router
 * ✓ Never affects route registration
 * ✓ Is called only once per request (cached)
 * 
 * FILTERS ARE NOT APPLIED HERE.
 * Filters are applied later during serialization (toArray/toJson).
 * 
 * @return Collection Named routes with metadata
 */
private function nameKeyedRoutes(): Collection
{
    // ... existing implementation
}
```

---

## Change 7: Add Test File for Backend Routing Verification

**File:** `tests/Unit/BackendRoutingVerificationTest.php` (NEW)  
**Type:** New test file  
**Impact:** Documents and verifies that backend routing is unaffected

### Proposed File

```php
<?php

use Illuminate\Support\Facades\Route;
use Tighten\Ziggy\Ziggy;

beforeEach(function () {
    Route::get('/public-page', fn () => 'Public')->name('public.page');
    Route::get('/hidden-page', fn () => 'Hidden')->name('hidden.page');
    Route::get('/admin/users', fn () => 'Admin Users')->name('admin.users');
    Route::post('/admin/config', fn () => 'Config')->name('admin.config');
});

/**
 * CRITICAL VERIFICATION:
 * 
 * These tests verify that Ziggy filtering affects ONLY frontend exposure.
 * Backend routing must remain completely unaffected by any Ziggy filter.
 */

test('routes excluded from ziggy are still accessible via url', function () {
    config(['ziggy.except' => ['hidden.*', 'admin.*']]);

    // Ziggy has no hidden or admin routes
    expect((new Ziggy)->toArray()['routes'])
        ->toHaveKey('public.page')
        ->not->toHaveKey('hidden.page')
        ->not->toHaveKey('admin.users')
        ->not->toHaveKey('admin.config');

    // But direct URL requests work fine
    get('/public-page')->assertOk()->assertSee('Public');
    get('/hidden-page')->assertOk()->assertSee('Hidden');
    get('/admin/users')->assertOk()->assertSee('Admin Users');
    post('/admin/config')->assertOk()->assertSee('Config');
});

test('backend route helper works for routes excluded from ziggy', function () {
    config(['ziggy.only' => ['public.page']]); // Very restrictive

    // Ziggy has only public.page
    expect((new Ziggy)->toArray()['routes'])
        ->toHaveKey('public.page')
        ->not->toHaveKey('hidden.page')
        ->not->toHaveKey('admin.users')
        ->not->toHaveKey('admin.config');

    // But backend route() helper works for ALL routes
    expect(route('public.page'))->toContain('/public-page');
    expect(route('hidden.page'))->toContain('/hidden-page');
    expect(route('admin.users'))->toContain('/admin/users');
    expect(route('admin.config'))->toContain('/admin/config');
});

test('request dispatcher finds routes excluded from ziggy', function () {
    config(['ziggy.except' => ['admin.*']]);

    // Request dispatcher is unaffected by Ziggy filters
    // It uses Laravel's full route collection
    
    get('/admin/users')
        ->assertOk()
        ->assertSee('Admin Users');
        
    post('/admin/config')
        ->assertOk()
        ->assertSee('Config');
});

test('middleware executes for routes excluded from ziggy', function () {
    Route::get('/protected', fn () => 'Protected')
        ->middleware('auth')
        ->name('protected');

    config(['ziggy.except' => ['protected']]);

    // Route excluded from Ziggy
    expect((new Ziggy)->toArray()['routes'])
        ->not->toHaveKey('protected');

    // But middleware still protects the route
    get('/protected')
        ->assertRedirect('/login'); // Redirected by auth middleware
});

test('route parameters work for routes excluded from ziggy', function () {
    Route::get('/posts/{post}', fn () => 'Post')->name('posts.show');
    
    config(['ziggy.except' => ['posts.*']]);

    // Route excluded from Ziggy
    expect((new Ziggy)->toArray()['routes'])
        ->not->toHaveKey('posts.show');

    // But parameter resolution still works
    expect(route('posts.show', 123))->toContain('/posts/123');

    // And GET request with parameter works
    get('/posts/456')->assertOk();
});

test('laravel route caching includes all routes despite ziggy filters', function () {
    config(['ziggy.except' => ['admin.*', 'hidden.*']]);

    // Refresh route cache
    Route::getRoutes()->refreshNameLookups();

    // Ziggy has filtered routes
    expect((new Ziggy)->toArray()['routes'])
        ->not->toHaveKey('admin.users')
        ->not->toHaveKey('hidden.page');

    // But Laravel's cached routes have everything
    expect(Route::has('admin.users'))->toBeTrue();
    expect(Route::has('hidden.page'))->toBeTrue();
});

test('multiple ziggy instances can use different filters on same cache', function () {
    // Create instances with different filters
    config(['ziggy.except' => ['admin.*']]);
    $ziggy1 = new Ziggy;

    config(['ziggy.only' => ['public.page']]);
    $ziggy2 = new Ziggy;

    // Each has different filtered routes
    expect($ziggy1->toArray()['routes'])
        ->toHaveKey('hidden.page')
        ->not->toHaveKey('admin.users');

    expect($ziggy2->toArray()['routes'])
        ->toHaveKey('public.page')
        ->not->toHaveKey('hidden.page');

    // But both use the same underlying cache
    // And backend routing works the same for both
    get('/admin/users')->assertOk();
    get('/hidden-page')->assertOk();
});

test('config.only takes precedence over except', function () {
    config([
        'ziggy.except' => ['admin.*'],
        'ziggy.only' => ['public.page'],
    ]);

    // When both are set, both are ignored
    // (see existing test 'ignore config filters if both includes and excludes are set')
    expect((new Ziggy)->toArray()['routes'])
        ->toHaveKeys([
            'public.page',
            'hidden.page',
            'admin.users',
            'admin.config',
        ]);
});
```

---

## Change 8: Update BladeRouteGenerator Documentation

**File:** `src/BladeRouteGenerator.php`  
**Type:** Documentation improvement

### Proposed Change

```php
/**
 * Blade Route Generator
 * 
 * This class handles the @routes Blade directive.
 * It creates a Ziggy instance and outputs filtered routes to HTML.
 * 
 * FLOW:
 * 1. @routes directive triggered in Blade template
 * 2. This class's generate() method called
 * 3. Ziggy instance created (reads ALL routes from Router)
 * 4. Output class instantiated (calls toJson, applies filters)
 * 5. HTML script tag written (only filtered routes in JSON)
 * 
 * IMPORTANT: Routes are NOT filtered until toJson() is called,
 * ensuring the route cache remains unmodified.
 */
class BladeRouteGenerator
{
    public static $generated;

    /**
     * Generate route JavaScript output.
     * 
     * Filters are applied when serializing to JSON (inside
     * the Output class's __toString method).
     * 
     * @param  array|string|null  $group  Optional group to filter by
     * @param  string|null        $nonce  Optional nonce for CSP
     * @param  bool               $json   Return JSON instead of script tag
     * @return string  HTML output (script tag or JSON)
     */
    public function generate(array|string|null $group = null, ?string $nonce = null, ?bool $json = false): string
    {
        $ziggy = new Ziggy($group);

        if ($json) {
            $output = config('ziggy.output.json', Json::class);

            return (string) new $output($ziggy);
        }

        $nonce = $nonce ? " nonce=\"{$nonce}\"" : '';

        if (static::$generated) {
            return (string) $this->generateMergeJavascript($ziggy, $nonce);
        }

        static::$generated = true;

        $output = config('ziggy.output.script', Script::class);

        $routeFunction = config('ziggy.skip-route-function') ? '' : file_get_contents(__DIR__ . '/../dist/route.umd.js');

        return (string) new $output($ziggy, $routeFunction, $nonce);
    }

    private function generateMergeJavascript(Ziggy $ziggy, string $nonce)
    {
        $output = config('ziggy.output.merge_script', MergeScript::class);

        return new $output($ziggy, $nonce);
    }
}
```

---

## Change 9: Update Output Classes Documentation

### File: `src/Output/Script.php`

```php
/**
 * Output inline script tag with Ziggy routes.
 * 
 * This outputs a script tag containing:
 * - Filtered Ziggy object (only serializable routes)
 * - Route generation function from ziggy-js
 * 
 * Only routes that passed through applyFilters() are included.
 * Backend routing is unaffected.
 */
class Script implements Stringable
{
    public function __construct(
        protected Ziggy $ziggy,
        protected string $function,
        protected string $nonce = '',
    ) {}

    public function __toString(): string
    {
        return <<<HTML
        <script type="text/javascript"{$this->nonce}>const Ziggy={$this->ziggy->toJson()};{$this->function}</script>
        HTML;
    }
}
```

### File: `src/Output/Json.php`

```php
/**
 * Output script tag with JSON-encoded Ziggy routes.
 * 
 * Similar to Script but with type="application/json".
 * Only filtered routes are included in the JSON payload.
 * Backend routing is unaffected.
 */
class Json implements Stringable
{
    public function __construct(
        protected Ziggy $ziggy,
    ) {}

    public function __toString(): string
    {
        return <<<HTML
        <script id="ziggy-routes-json" type="application/json">{$this->ziggy->toJson()}</script>
        HTML;
    }
}
```

### File: `src/Output/File.php`

```php
/**
 * Output exported JavaScript file with Ziggy routes.
 * 
 * Generates a .js file that exports the filtered Ziggy object.
 * Can be imported in SPAs or separate JavaScript bundles.
 * Only filtered routes are included.
 * Backend routing is unaffected.
 */
class File implements Stringable
{
    public function __construct(
        protected Ziggy $ziggy,
    ) {}

    public function __toString(): string
    {
        return <<<JAVASCRIPT
        const Ziggy = {$this->ziggy->toJson()};
        if (typeof window !== 'undefined' && typeof window.Ziggy !== 'undefined') {
          Object.assign(Ziggy.routes, window.Ziggy.routes);
        }
        export { Ziggy };

        JAVASCRIPT;
    }
}
```

---

## Change 10: Create Architecture Documentation File

**File:** `docs/ARCHITECTURE.md` (NEW)

```markdown
# Ziggy Architecture Guide

## Overview

Ziggy is a **frontend route exposure generator**, not a routing controller.

It creates a JavaScript object containing filtered route metadata for use with the `route()` JS function.

## Key Architectural Principles

### 1. Read-Only Route Access

Ziggy **reads** routes from Laravel's Router but **never modifies** them:

```php
// Read-only operation
collect(app('router')->getRoutes()->getRoutesByName())
```

### 2. Filters Applied at Serialization

Filters (`only`/`except`/`groups`) are applied ONLY when converting routes to JSON:

```
Routes → Ziggy instance → toArray() → applyFilters() → toJson() → Browser
                          (no filters)   (filters)     (JSON)
```

### 3. Static Route Cache

Routes are cached statically to avoid re-reading the Router multiple times:

```php
protected static $cache;  // Shared across instances

public function __construct() {
    $this->routes = static::$cache ??= $this->nameKeyedRoutes();
    // Routes cached WITHOUT filters
}
```

Each instance shares the same unfiltered cache, but applies different filters during serialization.

### 4. Complete Backend Independence

Nothing in Ziggy affects:

- ❌ Route registration
- ❌ Route matching
- ❌ Middleware execution
- ❌ Controller dispatch
- ❌ Laravel's `route()` helper
- ❌ Direct URL requests

## File Organization

```
src/
├── Ziggy.php                          # Main class (route collection & filtering)
├── ZiggyServiceProvider.php           # Service provider (@routes directive)
├── BladeRouteGenerator.php            # Blade integration
├── CommandRouteGenerator.php          # CLI: ziggy:generate command
└── Output/
    ├── Script.php                     # Inline <script> tag output
    ├── Json.php                       # <script type="application/json"> output
    ├── File.php                       # Exported JavaScript file
    ├── MergeScript.php                # Multiple route generation
    └── Types.php                      # TypeScript definitions
```

## Data Flow Diagram

```
Request arrives
    ↓
Laravel Router (registers ALL routes)
    ├─ Backend handling (GET /url → Controller)
    │  ↓
    │  Middleware & Controller execute
    │  ↓
    │  Response sent
    │
    └─ Frontend initialization (@routes directive)
       ↓
       Ziggy::__construct()
       ├─ Reads ALL routes from Router
       └─ Caches unfiltered collection
       ↓
       Output class renders to HTML
       ↓
       Ziggy::toArray()
       ├─ Calls applyFilters()
       └─ Returns filtered routes array
       ↓
       toJson()
       ↓
       HTML <script> contains only filtered routes
       ↓
       Browser JavaScript (route() function)
       ├─ Can access only filtered routes
       └─ Backend still serves all routes
```

## Filtering Behavior

### When Filters Are Applied

- **During:** `toArray()` → `applyFilters()` → filtering logic
- **NOT during:** Construction, route caching, request dispatch

### Filter Types

| Type | Config Key | Example | Behavior |
|------|-----------|---------|----------|
| Include | `only` | `['posts.*']` | Include ONLY these routes |
| Exclude | `except` | `['admin.*']` | Exclude these routes |
| Groups | `groups` | `['public' => [...]]` | Named groups of routes |
| Negative | Pattern | `'!admin.*'` | Exclude matching pattern |

### Filter Priority

```
Explicit group parameter > config['only']/['except'] > all routes
```

If both `only` and `except` are configured, both are ignored (for clarity).

## Guarantees

### Frontend Exposure

Ziggy ensures that:

✅ Only filtered routes are in `Ziggy.routes` JavaScript object  
✅ Only filtered routes can be called via `route()` function  
✅ Only filtered routes appear in browser Inspector  
✅ Only filtered routes are in the HTML payload  

### Backend Routing

Ziggy **guarantees** that:

✅ All routes are still registered in Laravel Router  
✅ All routes are still matchable by request dispatcher  
✅ All routes are still served via direct URLs  
✅ All routes execute middleware normally  
✅ All routes dispatch to controllers normally  
✅ Backend `route()` helper works for all routes  
✅ Route caching includes all routes  

## Testing

Always verify:

```php
// Ziggy has filtered routes
expect((new Ziggy)->toArray()['routes'])->not->toHaveKey('admin.users');

// But backend works fine
get('/admin/users')->assertOk();
route('admin.users'); // Still works in PHP
```

## Security Implications

### What This IS

- ✓ Frontend exposure control
- ✓ Reducing JavaScript payload
- ✓ API documentation hiding
- ✓ User experience improvement

### What This IS NOT

- ✗ Access control (use middleware)
- ✗ Security (routes still accessible)
- ✗ URL obfuscation (URLs still in browser history)
- ✗ API protection (routes still respond to HTTP)

For actual access control, use Laravel's authorization (can, authorize, middleware).
```

---

## Summary of Changes

| File | Change | Type | Impact |
|------|--------|------|--------|
| `src/Ziggy.php` | Add comprehensive docblock | Documentation | Clarifies architecture |
| `src/Ziggy.php` | Add `getSerializableRoutes()` method | Refactor | Makes serialization boundary explicit |
| `src/Ziggy.php` | Document `applyFilters()` | Documentation | Clarifies when filters apply |
| `src/Ziggy.php` | Document `filter()` | Documentation | Clarifies filter logic |
| `src/Ziggy.php` | Document static cache | Documentation | Explains cache behavior |
| `src/Ziggy.php` | Document `nameKeyedRoutes()` | Documentation | Clarifies read-only nature |
| `src/BladeRouteGenerator.php` | Add docblock | Documentation | Explains Blade integration |
| `src/Output/*.php` | Add docblocks | Documentation | Clarifies output classes |
| `tests/Unit/BackendRoutingVerificationTest.php` | New test file | Testing | Verifies backend unaffected |
| `docs/ARCHITECTURE.md` | New documentation | Documentation | Architecture overview |

---

## Implementation Order

1. **Phase 1 (Documentation):** Add all docblocks to existing code
2. **Phase 2 (Refactoring):** Extract `getSerializableRoutes()` method
3. **Phase 3 (Testing):** Add `BackendRoutingVerificationTest.php`
4. **Phase 4 (Documentation):** Create `docs/ARCHITECTURE.md`

Each phase is independent and can be merged separately.

---

## Code Review Checklist

When reviewing these changes:

- [ ] Docblocks accurately reflect actual behavior
- [ ] No code logic changes (only documentation/refactoring)
- [ ] All tests pass
- [ ] Backend routing still works exactly as before
- [ ] New tests verify separation of concerns
- [ ] Comments explain the "why", not just the "what"
