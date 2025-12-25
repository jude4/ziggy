# Ziggy Route Filtering Analysis: Architecture & Implementation

## Executive Summary

Ziggy is **strictly a frontend route map generator**, not a route controller or request handler. It:
- ✅ Reads Laravel routes **after** they've been registered and cached
- ✅ Selectively exposes a **filtered subset** to the browser via JavaScript
- ❌ **Never** prevents or blocks Laravel from serving routes
- ❌ **Never** modifies Laravel's route registration or matching

Routes excluded via `config/ziggy.php` (`only`/`except`) are:
1. **Never serialized** into JSON
2. **Never sent** to the browser
3. **Never accessible** via `route()` JavaScript function
4. **Still fully accessible** via direct URL visits and backend routing

---

## Architecture Overview: Data Flow

```
┌─────────────────────────────────────────────────────────────┐
│                 Laravel Bootstrap                           │
│              (routes/web.php, api.php, etc.)               │
└────────────────────┬────────────────────────────────────────┘
                     │
                     ├─ Registers ALL routes in Router
                     ├─ Routes are matched for requests
                     └─ Routes are cached (if configured)
                     
                     ▼
┌─────────────────────────────────────────────────────────────┐
│         Ziggy Initialization (@routes directive)            │
│        (BladeRouteGenerator::generate() called)            │
└────────────────┬──────────────────────────────────────────┘
                 │
                 ├─ Creates Ziggy instance
                 ├─ Reads ALL routes from Router
                 ├─ Applies ONLY/EXCEPT filters (PHP-side)
                 └─ Serializes filtered routes to JSON
                 
                 ▼
┌─────────────────────────────────────────────────────────────┐
│       HTML Output (JavaScript Payload)                      │
│    Only FILTERED routes sent to browser                    │
└─────────────────────────────────────────────────────────────┘
                 
                 ▼
┌─────────────────────────────────────────────────────────────┐
│    Browser JavaScript (route() function)                    │
│    Can only generate URLs for exposed routes               │
└─────────────────────────────────────────────────────────────┘


CRITICAL SEPARATION:
│
├─ Backend Route Matching (Laravel Router)
│  └─ Unaffected by Ziggy filtering
│  └─ ALL routes serve normally when visited
│
└─ Frontend Route Mapping (Ziggy)
   └─ Only filtered routes sent to JS
   └─ No impact on backend serving

```

---

## Code-Level Analysis

### 1. Route Collection Phase

**File:** [src/Ziggy.php](src/Ziggy.php#L99-L149)

**Method:** `nameKeyedRoutes()` - Private method called during construction

```php
private function nameKeyedRoutes(): Collection
{
    // Step 1: Get ALL registered routes from Laravel Router
    [$fallbacks, $routes] = collect(app('router')->getRoutes()->getRoutesByName())
        ->reject(fn ($route) => str_starts_with($route->getName(), 'generated::'))
        ->partition('isFallback');

    // Step 2: Resolve model bindings
    $bindings = $this->resolveBindings($routes->toArray());

    // Step 3: Include fallback routes
    $fallbacks->each(fn ($route, $name) => $routes->put($name, $route));

    // Step 4: Convert to route metadata
    return tap($this->folioRoutes(), fn ($all) => $routes->each(
        fn ($route, $name) => $all->put(
            $name,
            collect($route)->only(['uri', 'methods', 'wheres'])
                ->put('domain', $route->domain())
                ->put('parameters', $route->parameterNames())
                ->put('bindings', $bindings[$route->getName()] ?? [])
                // ... additional metadata
        )
    ));
}
```

**Key Points:**
- ✅ Gets routes from `app('router')->getRoutes()->getRoutesByName()`
- ✅ This is **read-only** - retrieves already-registered routes
- ✅ Does **not** register, modify, or delete routes from Laravel
- ✅ Routes remain in Laravel's router regardless

---

### 2. Filtering Phase (Critical)

**File:** [src/Ziggy.php](src/Ziggy.php#L37-M96)

**Method:** `applyFilters($group)` - Applied when serializing

```php
private function applyFilters($group)
{
    if ($group) {
        return $this->group($group);  // Filter by named group
    }

    // Check config for 'only' list (include pattern)
    if (config()->has('ziggy.only') && ! config()->has('ziggy.except')) {
        return $this->filter(config('ziggy.only'))->routes;  // Include matching
    }

    // Check config for 'except' list (exclude pattern)
    if (config()->has('ziggy.except') && ! config()->has('ziggy.only')) {
        return $this->filter(config('ziggy.except'), false)->routes;  // Exclude matching
    }

    return $this->routes;  // No filters, return all
}

public function filter($filters = [], $include = true): self
{
    $filters = Arr::wrap($filters);
    
    $reject = collect($filters)->every(
        fn (string $pattern) => str_starts_with($pattern, '!')
    );

    // Filtering logic: removes/keeps routes based on patterns
    $this->routes = $reject
        ? $this->routes->reject(...)  // Negative patterns: remove matching
        : $this->routes->filter(...);  // Positive patterns: keep only matching

    return $this;
}
```

**Critical Details:**
- ✅ `applyFilters()` is called **only when serializing** (in `toArray()`)
- ✅ Filtering happens **in memory** on the Ziggy instance
- ✅ Does **not** touch Laravel's Router
- ✅ Only affects what gets sent to JavaScript

**When Filters Are Applied:**

1. **Blade Directive** (`@routes`):
```php
// In BladeRouteGenerator::generate()
$ziggy = new Ziggy($group);
// ... later, when rendering:
return (string) new $output($ziggy);  // triggers jsonSerialize()
```

2. **CLI Command** (`ziggy:generate`):
```php
// In CommandRouteGenerator::handle()
$ziggy = new Ziggy($this->option('group'), ...);

if ($this->option('except') && ! $this->option('only')) {
    $ziggy->filter(explode(',', $this->option('except')), false);
} else if ($this->option('only') && ! $this->option('except')) {
    $ziggy->filter(explode(',', $this->option('only')));
}
// Filtering explicitly applied before serialization
```

---

### 3. Serialization Phase (Frontend Exposure)

**File:** [src/Ziggy.php](src/Ziggy.php#L144-M162)

```php
public function toArray(): array
{
    return [
        'url' => $this->url,
        'port' => parse_url($this->url, PHP_URL_PORT) ?? null,
        'defaults' => app('url')->getDefaultParameters(),
        'routes' => $this->applyFilters($this->group)->toArray(),  // ← Filters applied HERE
    ];
}

public function jsonSerialize(): array
{
    return [
        ...($routes = $this->toArray()),
        'defaults' => (object) $routes['defaults'],
    ];
}

public function toJson(int $options = 0): string
{
    return json_encode($this->jsonSerialize(), $options);  // ← Converted to JSON
}
```

**Output Classes** (where filtered JSON reaches browser):

**[src/Output/Script.php](src/Output/Script.php)** - Inline script tag:
```php
public function __toString(): string
{
    return <<<HTML
    <script type="text/javascript"{$this->nonce}>const Ziggy={$this->ziggy->toJson()};{$this->function}</script>
    HTML;
}
```

**[src/Output/Json.php](src/Output/Json.php)** - Script tag with type="application/json":
```php
public function __toString(): string
{
    return <<<HTML
    <script id="ziggy-routes-json" type="application/json">{$this->ziggy->toJson()}</script>
    HTML;
}
```

**[src/Output/File.php](src/Output/File.php)** - Exported JavaScript file:
```php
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
```

**What's Sent to Browser:**
✅ Only `$this->applyFilters($this->group)->toArray()['routes']`
✅ Excluded routes **never included** in JSON
✅ Result: Routes cannot be accessed via `route()` JS function

---

### 4. Service Provider Registration

**File:** [src/ZiggyServiceProvider.php](src/ZiggyServiceProvider.php)

```php
protected function registerDirective(BladeCompiler $blade): void
{
    $blade->directive('routes', fn ($group) => "<?php echo app('" . BladeRouteGenerator::class . "')->generate({$group}); ?>");
}
```

**Flow:**
1. When `@routes` appears in Blade template
2. PHP code executes: `app(BladeRouteGenerator::class)->generate($group);`
3. `BladeRouteGenerator::generate()` creates a new `Ziggy` instance
4. Filters are applied via `applyFilters()` 
5. Serialized JSON is output to HTML

---

## Configuration and Filter Application

### How Config Filters Work

**File:** `config/ziggy.php` (example):
```php
return [
    'only' => ['posts.*', 'home'],  // Include ONLY these routes
    // OR
    'except' => ['admin.*', 'secret.*'],  // Exclude these routes
    
    'groups' => [
        'public' => ['posts.*', 'home'],
        'admin' => ['admin.*'],
    ],
];
```

**Applying Filters:**

| Method | Config | Behavior |
|--------|--------|----------|
| **Blade** | `only`/`except` | Automatically applied via `applyFilters()` |
| **Blade** | `group` param | `@routes('admin')` filters by group |
| **CLI** | `--only` flag | `ziggy:generate --only=posts.*,home` |
| **CLI** | `--except` flag | `ziggy:generate --except=admin.*` |
| **CLI** | `--group` flag | `ziggy:generate --group=public` |

---

## Proof: Separation Between Frontend & Backend

### Test Case 1: Route Is In Config 'except'

**Setup:**
```php
config(['ziggy.except' => ['admin.*']]);

Route::get('/admin/users', fn () => 'Admin Users')->name('admin.users');
Route::get('/posts', fn () => 'Posts')->name('posts.index');
```

**Result:**

| Aspect | Outcome | Evidence |
|--------|---------|----------|
| **Ziggy JS** | `admin.users` NOT in `Ziggy.routes` | Cannot call `route('admin.users')` |
| **Browser** | Route invisible in Inspector | No JSON entry |
| **Backend** | `GET /admin/users` still served | Laravel router untouched |
| **URL Visit** | `https://app.local/admin/users` → Works ✅ | Route controller executes normally |

**Test from codebase:**
```php
// tests/Unit/ZiggyTest.php
test('exclude routes using config', function () {
    config(['ziggy.except' => ['posts.s*', 'home', 'admin.*']]);

    expect((new Ziggy)->toArray()['routes'])
        ->toHaveCount(3)
        ->toHaveKeys([
            'posts.index',
            'postComments.index',
            'postComments.show',
        ]);
    // admin.users.index is NOT in the array
});
```

### Why Backend Routes Still Work

**The Critical Truth:**

Ziggy **reads from** the Router after registration:
```php
app('router')->getRoutes()->getRoutesByName()  // ← Read-only access
```

It **never**:
- ❌ Modifies `app('router')`
- ❌ Removes routes from the Route collection
- ❌ Affects route matching logic
- ❌ Changes middleware or controllers

**Laravel's Route Matching:**

When a request arrives:
```
Request → Laravel Router Middleware → Route Matching → Dispatch Handler
                                          ↑
                              Uses ALL registered routes
                              (Ziggy didn't remove any)
```

---

## Current Implementation Assessment

### Strengths ✅

1. **Clean Separation of Concerns**
   - Route collection (private `nameKeyedRoutes()`)
   - Filtering (private `applyFilters()`)
   - Serialization (public `toArray()`)
   - Output classes handle formatting

2. **Immutable Architecture**
   - `Ziggy` reads Laravel routes, never modifies them
   - Caching at `$routes` collection level, not Router level
   - Each instance has its own filtered state

3. **Multiple Filter Types**
   - Include patterns: `only`
   - Exclude patterns: `except`
   - Named groups: `groups`
   - Negative patterns: `!admin.*`

4. **Explicit Serialization Point**
   - `applyFilters()` called in `toArray()` only
   - Clear when routes reach the frontend
   - Easy to audit: follow `toJson()` calls

### Potential Improvements 🔧

#### Issue 1: Unclear Filter Application Timing

**Current behavior:**
```php
public function __construct(
    protected array|string|null $group = null,
    protected ?string $url = null,
) {
    $this->routes = static::$cache ??= $this->nameKeyedRoutes();
    // ← Routes cached immediately, filters NOT applied here
}

public function toArray(): array
{
    return [
        'routes' => $this->applyFilters($this->group)->toArray(),  // ← Applied here
    ];
}
```

**Problem:** Constructor doesn't apply filters, but `toArray()` does. This is correct but can be confusing.

**Improvement:**
```php
/**
 * Get filtered routes array for serialization.
 * 
 * IMPORTANT: Filters are applied only during serialization,
 * not during instantiation. This ensures:
 * 1. Route cache is reusable across instances
 * 2. Filters only affect frontend exposure (via toArray/toJson)
 * 3. Backend routing is completely unaffected
 */
private function getFilteredRoutes(): Collection
{
    return $this->applyFilters($this->group);
}

public function toArray(): array
{
    return [
        'url' => $this->url,
        'port' => parse_url($this->url, PHP_URL_PORT) ?? null,
        'defaults' => app('url')->getDefaultParameters(),
        'routes' => $this->getFilteredRoutes()->toArray(),
    ];
}
```

#### Issue 2: Static Cache Could Be Confusing

**Current:**
```php
protected static $cache;

public function __construct(...) {
    $this->routes = static::$cache ??= $this->nameKeyedRoutes();
}

public static function clearRoutes()
{
    static::$cache = null;
}
```

**Consideration:**
- Cache is at class level, not instance level
- Each instance shares same route collection
- `clearRoutes()` is available but not used after requests

**Better documentation:**
```php
/**
 * Static cache of all application routes.
 * 
 * This cache is:
 * - Populated once per request (or from route cache)
 * - Shared across all Ziggy instances in a request
 * - Read-only (filters don't modify it)
 * - Safe to use: static cache never reaches frontend
 * 
 * Exclusion from Ziggy (via only/except) does NOT affect
 * this cache or Laravel's route matching.
 */
protected static $cache;
```

---

## Verification with Test Cases

### Test: Excluded Routes Still Accessible (Not in Current Tests)

**Recommended Addition:**

```php
// tests/Unit/ZiggyTest.php
test('excluded routes remain accessible via URL', function () {
    config(['ziggy.except' => ['admin.*']]);

    Route::get('/admin/secret', fn () => 'Secret')->name('admin.secret');
    
    // Route is excluded from Ziggy
    expect((new Ziggy)->toArray()['routes'])->not->toHaveKey('admin.secret');
    
    // But the route still exists in Laravel's router
    expect(Route::getRoutes()->getByName('admin.secret'))->not->toBeNull();
    
    // And GET request to it succeeds
    get('/admin/secret')->assertOk();
});
```

---

## Architectural Diagram: Request Flow

### Scenario: User navigates to excluded route URL

```
1. User enters URL: https://app.local/admin/users
   (admin.users excluded via config['ziggy.except'])

2. HTTP Request arrives at Laravel app
   ↓
3. Route Matching (uses ALL registered routes)
   - admin.users route exists in Router
   - Middleware and controller execute
   - Response sent ✅

4. Ziggy JS is NOT involved (route() function never called)
   - Browser Ziggy object has no admin.users in routes
   - Irrelevant: request was direct URL, not route() call
```

### Scenario: JavaScript calls route('admin.users')

```
1. Browser JS calls: route('admin.users')
   ↓
2. Router.js checks Ziggy.routes['admin.users']
   ↓
3. Not found (config['ziggy.except'] excluded it)
   ↓
4. Error: "route() function: route 'admin.users' not found"
   - This is correct behavior
   - Route is hidden from frontend
   - Backend still serves it fine
```

---

## Security Implications

### What This ISN'T

❌ **Not a security mechanism** - Excluded routes are still in source HTML comments/network tab  
❌ **Not access control** - Backend routing not affected  
❌ **Not hiding URLs** - URLs are still publicly accessible if known  
❌ **Not API protection** - All routes still respond to HTTP requests

### What This IS

✅ **Frontend exposure control** - Prevents `route()` JS function from being used  
✅ **API documentation hiding** - Routes aren't visible in dev tools  
✅ **Cleaner UX** - Reduced JavaScript payload  
✅ **Workflow support** - Can expose different routes to different user types  

### Proper Use Case

```php
// config/ziggy.php
return [
    'only' => [
        'posts.*',
        'comments.*',
        'users.show',
        // Public-facing routes only
        // Admin routes NOT exposed to frontend JS
    ],
];
```

Even if admin knows `/admin/users` URL, they can visit it directly. This config just ensures:
- Admin routes don't appear in Ziggy routes object
- `route('admin.users.index')` in frontend JS fails gracefully
- Backend still routes requests normally

---

## Recommendations for Robustness

### 1. Document Serialization Boundary

**Add to [src/Ziggy.php](src/Ziggy.php):**
```php
/**
 * CRITICAL ARCHITECTURE NOTE:
 * 
 * Ziggy only controls FRONTEND EXPOSURE via JavaScript.
 * It is NOT a routing controller and does NOT affect:
 * 
 * ✗ Laravel's route registration
 * ✗ Route matching for HTTP requests
 * ✗ Middleware or controller execution
 * ✗ Backend route accessibility
 * 
 * Config 'only'/'except' filters apply ONLY when:
 * - Serializing to JSON (toArray/toJson)
 * - Generating JavaScript output (@routes directive, ziggy:generate)
 * 
 * Filters DO NOT affect:
 * - Route::getRoutes()->getRoutesByName() (Laravel Router)
 * - Direct URL requests
 * - Backend route() helper function
 * 
 * This guarantees excluded routes remain accessible at their
 * URLs even though they're hidden from Ziggy.routes in frontend.
 */
```

### 2. Explicit Frontend/Backend Separation Tests

```php
// tests/Unit/ZiggyTest.php
test('filtering ziggy routes does not affect backend routing', function () {
    config(['ziggy.except' => ['admin.*', 'secret.*']]);

    Route::get('/admin/panel', fn () => 'Admin')->name('admin.panel');
    Route::get('/public', fn () => 'Public')->name('public.home');

    // Backend: Laravel can still generate URLs for all routes
    expect(route('admin.panel'))->toContain('/admin/panel');
    expect(route('public.home'))->toContain('/public');

    // Frontend: Ziggy only has public.home
    $ziggy = (new Ziggy)->toArray()['routes'];
    expect($ziggy)->toHaveKey('public.home');
    expect($ziggy)->not->toHaveKey('admin.panel');

    // HTTP requests: All routes still accessible
    get('/admin/panel')->assertOk();
    get('/public')->assertOk();
});
```

### 3. Clarify `applyFilters()` Method

```php
private function applyFilters($group)
{
    // Only called during serialization (toArray), not instantiation
    // This is intentional: allows cache reuse and guarantees
    // backend routing is unaffected
    
    if ($group) {
        return $this->group($group);
    }

    if (config()->has('ziggy.only') && ! config()->has('ziggy.except')) {
        return $this->filter(config('ziggy.only'))->routes;
    }

    if (config()->has('ziggy.except') && ! config()->has('ziggy.only')) {
        return $this->filter(config('ziggy.except'), false)->routes;
    }

    return $this->routes;
}
```

### 4. Add Method Documentation

```php
/**
 * Serialize Ziggy to array with filters applied.
 * 
 * Filters (only/except config) are applied at this point
 * to ensure they only affect the JavaScript payload sent
 * to the browser, not the cached routes or Laravel routing.
 * 
 * @return array The filtered routes array suitable for JSON
 */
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

---

## Summary Table: Filter Impact Matrix

| Aspect | Impact of `only`/`except` | Reason |
|--------|--------------------------|--------|
| **Ziggy.routes (JS)** | 🚫 Removed from JSON | Filtered at serialization |
| **route() function (JS)** | 🚫 Cannot call excluded | Routes not in Ziggy object |
| **Browser Inspector** | 🚫 Not visible | Not sent to browser |
| **Network Payload** | ✅ Reduced size | Only filtered routes in HTML |
| **Laravel Router** | ✅ Unchanged | Ziggy is read-only |
| **route() helper (PHP)** | ✅ Still works | Backend function unaffected |
| **Direct URL access** | ✅ Still works | HTTP routing unchanged |
| **Middleware** | ✅ Still executes | Routes still registered |
| **Controllers** | ✅ Still execute | No impact on dispatching |
| **Route caching** | ✅ Still works | Cache includes all routes |

---

## Conclusion

Ziggy's architecture is **sound and well-designed**. The current implementation:

1. ✅ **Correctly separates** frontend exposure from backend routing
2. ✅ **Never modifies** Laravel's route registration
3. ✅ **Ensures** excluded routes remain fully functional
4. ✅ **Filters at serialization point**, not at registration
5. ✅ **Reuses route cache** across instances

The `only`/`except` filters work exactly as intended:
- They affect **only** what reaches the browser
- They **never** affect backend route resolution
- They are **guaranteed** to be frontend-only by architecture

### Recommended Next Steps

1. **Add documentation comments** to clarify the serialization boundary
2. **Add tests** verifying backend routes work when excluded from Ziggy
3. **Update README** with explicit statement about routing separation
4. **Consider marking** `applyFilters()` with explicit architecture notes
