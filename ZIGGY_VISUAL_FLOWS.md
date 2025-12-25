# Ziggy Route Filtering: Visual Flow & Detailed Diagrams

## Complete Request/Response Flow

### Scenario 1: Frontend Calls route() Function

```
Browser JavaScript Execution
├─ User interaction triggers: route('admin.users', {id: 1})
│
├─ Browser checks: Ziggy.routes['admin.users']?
│  └─ Config: ziggy.except=['admin.*']
│  └─ Result: Undefined (excluded from Ziggy)
│
└─ Error: Route 'admin.users' not found
   └─ This is intentional!

Meanwhile:
├─ Backend route is still registered
├─ Backend route() helper works fine
└─ Direct GET /admin/users still 200 OK
```

### Scenario 2: User Navigates to URL Directly

```
User enters URL: https://app.local/admin/users
│
└─ HTTP GET /admin/users
   │
   ├─ Laravel Kernel receives request
   │  └─ Ziggy is not involved (this happens before frontend loading)
   │
   ├─ Route Dispatcher matches /admin/users
   │  └─ Finds: admin.users route (exists in Router, Ziggy didn't remove it)
   │
   ├─ Middleware executes
   │  └─ auth, role:admin, etc.
   │
   ├─ Controller handles request
   │  └─ Response: "Admin Users" (200 OK)
   │
   └─ HTML response sent to browser
      ├─ Contains @routes Blade directive
      └─ @routes applies filters (admin.users excluded from Ziggy.routes)

Result: ✅ Page loads, admin content shows
But: Ziggy.routes doesn't have admin.users (not relevant for direct navigation)
```

---

## Detailed Execution Timeline

```
Time    Event                                    Ziggy State              Laravel Router
────────────────────────────────────────────────────────────────────────────────────────
0ms     App bootstrap
        ├─ routes/web.php loaded
        └─ All routes registered              (empty)                 [admin, posts, ...]
                                                                      ↓
        Config loaded:
        ├─ ziggy.except = ['admin.*']
        └─ ziggy.only = null

1ms     HTTP request arrives
        ├─ GET /admin/users
        └─ Route dispatcher starts            (not yet created)       Searches routes
                                                                      ├─ Finds admin.users
                                                                      └─ Middleware → Controller

2ms     Page rendering starts
        ├─ Blade template parsed
        └─ @routes directive found            (not yet created)       (unchanged)

3ms     @routes directive executes
        ├─ BladeRouteGenerator::generate()
        └─ Creates: new Ziggy()               Routes created          (unchanged)
                                              (all routes, no filter)

4ms     Ziggy constructor
        ├─ Reads from Router (read-only)
        ├─ Caches all routes
        └─ Returns instance                   [admin, posts, ...]     (unchanged)
                                              (cached, unfiltered)

5ms     Output class instantiated
        ├─ new Script($ziggy)
        └─ Calls __toString()                 (no change)             (unchanged)

6ms     Script renders
        ├─ Calls $ziggy->toJson()
        ├─ Which calls jsonSerialize()
        ├─ Which calls toArray()              FILTERING APPLIED       (unchanged)
        └─ Which calls applyFilters()         ├─ Reads config
                                              ├─ Applies except filter
                                              └─ Returns [posts, ...]

7ms     JSON encoding
        ├─ json_encode(filtered routes)
        └─ Creates JSON string                JSON with filtered      (unchanged)
                                              routes ready for HTML

8ms     HTML output
        ├─ <script>const Ziggy={...};</script>
        └─ Response sent to browser           Sent to browser         (unchanged)

9ms     Request complete
        ├─ Controller response merged
        ├─ Full HTML sent to client
        └─ Backend routing succeeded ✅      (all routes used)        (unchanged)

10ms    Browser receives HTML
        ├─ Parses <script> tag
        ├─ JavaScript var Ziggy created
        └─ Ziggy.routes = {posts, ...}       ✅ In browser            (unchanged)
                                             (filtered only)

────────────────────────────────────────────────────────────────────────────────────────

KEY INSIGHT:
- Filtering happens at step 6 (toArray)
- Only affects output sent to browser
- Router remains unchanged throughout
- Backend routing completes at step 9
```

---

## Code Path Diagram

```
Laravel App Boots
    │
    ├─ Load routes (routes/web.php, etc.)
    │  └─ All routes registered in Router
    │
    └─ Configure (config/ziggy.php)
       └─ Set except/only/groups

HTTP Request Arrives
    │
    ├─ Route Dispatcher
    │  ├─ Reads from Router (has ALL routes)
    │  ├─ Matches route
    │  └─ Executes middleware → controller
    │
    └─ Page rendering
       │
       ├─ Blade template
       │  │
       │  ├─ @routes directive
       │  │  │
       │  │  └─ BladeRouteGenerator::generate()
       │  │     │
       │  │     ├─ new Ziggy()
       │  │     │  │
       │  │     │  ├─ __construct()
       │  │     │  │  ├─ Reads routes via nameKeyedRoutes()
       │  │     │  │  ├─ Caches: static::$cache
       │  │     │  │  └─ Returns instance
       │  │     │  │     ├─ $this->routes = [ALL routes unfiltered]
       │  │     │  │     └─ No filtering yet
       │  │     │  │
       │  │     │  ├─ new Script($ziggy)
       │  │     │  │  │
       │  │     │  │  └─ __toString()
       │  │     │  │     │
       │  │     │  │     └─ $ziggy->toJson()
       │  │     │  │        │
       │  │     │  │        └─ jsonSerialize()
       │  │     │  │           │
       │  │     │  │           └─ toArray()
       │  │     │  │              │
       │  │     │  │              ├─ applyFilters()  ← FILTERING HERE
       │  │     │  │              │  ├─ Check config
       │  │     │  │              │  └─ Return filtered subset
       │  │     │  │              │
       │  │     │  │              └─ Return array with filtered routes
       │  │     │  │                 │
       │  │     │  │                 └─ json_encode()
       │  │     │  │                    │
       │  │     │  │                    └─ JSON string created
       │  │     │  │
       │  │     │  └─ HTML: <script>const Ziggy={...}</script>
       │  │     │
       │  │     └─ Return HTML string
       │  │
       │  └─ HTML rendered with filtered Ziggy
       │
       └─ Response sent to browser with:
          ├─ Controller response (backend data)
          └─ Ziggy.routes (filtered routes for JS)


Browser Loads Page
    │
    └─ JavaScript executes
       ├─ Ziggy object available
       ├─ Ziggy.routes = {filtered routes}
       └─ route() function available
          ├─ Can call: route('posts.index')  ✅
          └─ Can't call: route('admin.users') ❌ (excluded)


BUT ALWAYS:
Backend routes are served regardless of Ziggy filtering
├─ GET /admin/users → Works (route exists, controller executes)
├─ route('admin.users') in PHP → Works (backend helper has all routes)
└─ Middleware → Works (executes before response sent)
```

---

## Filter Application Point

```
Ziggy Instance Lifecycle
│
├─ Constructor
│  ├─ Read routes from Router ✓
│  ├─ Cache them
│  ├─ $this->routes = [ALL routes]
│  ├─ NO filtering here ✓
│  └─ Return Ziggy instance
│
├─ Instance in memory
│  ├─ Contains all routes
│  ├─ Ready for output
│  └─ Still no filtering
│
├─ Serialization triggered (toArray / toJson / jsonSerialize)
│  ├─ Call applyFilters() ← FILTERING HAPPENS HERE
│  ├─ Only/except config checked
│  ├─ Pattern matching applied
│  ├─ Filtered collection returned
│  └─ Only filtered routes reach JSON
│
├─ JSON creation
│  ├─ json_encode(filtered routes)
│  └─ Result: JSON with only filtered routes
│
└─ HTML output
   ├─ <script>const Ziggy={filtered routes};</script>
   └─ Sent to browser


CRITICAL POINT:
          Constructor              Serialization
               │                        │
               ├─ Routes cached ────────┤─ Routes filtered
               ├─ No filtering ─────────┤─ Applied here only
               └─ Backend routes ───────┤─ Completely unaffected
                  still available
```

---

## Memory State During Execution

```
At Step: Constructor
┌────────────────────────────────────┐
│ Ziggy Instance                     │
├────────────────────────────────────┤
│ $this->routes = Collection {       │
│   'home' => {...},                 │
│   'posts.index' => {...},          │
│   'admin.users' => {...},          │ ← ALL routes cached
│   'admin.config' => {...},         │
│   ...                              │
│ }                                  │
└────────────────────────────────────┘

At Step: Serialization (toArray)
┌────────────────────────────────────┐
│ Ziggy Instance (unchanged)         │
├────────────────────────────────────┤
│ $this->routes = Collection {       │
│   'home' => {...},                 │
│   'posts.index' => {...},          │ ← Original still here
│   'admin.users' => {...},          │
│   'admin.config' => {...},         │
│   ...                              │
│ }                                  │
└────────────────────────────────────┘
  │
  ├─ applyFilters() called
  │
  ▼
  ┌────────────────────────────────────┐
  │ Inside applyFilters()              │
  ├────────────────────────────────────┤
  │ $this->filter(['admin.*'], false)  │
  │                                    │
  │ Operating on: $this->routes        │
  │ But returning filtered Collection  │
  │                                    │
  │ Result = Collection {              │
  │   'home' => {...},                 │
  │   'posts.index' => {...},          │
  │   ...                              │ ← admin routes removed
  │ }                                  │
  └────────────────────────────────────┘
    │
    └─ Passed to json_encode()
       │
       └─ Only filtered routes in JSON
          │
          └─ Sent to browser


Laravel Router (unchanged)
┌────────────────────────────────────┐
│ Route Collection                   │
├────────────────────────────────────┤
│ 'home' => Route {...}              │
│ 'posts.index' => Route {...}       │
│ 'admin.users' => Route {...}       │ ← Still here!
│ 'admin.config' => Route {...}      │ ← Still here!
│ ...                                │
└────────────────────────────────────┘
  │
  └─ Used by dispatcher to serve requests
     ├─ GET /admin/users → 200 OK ✅
     └─ Route matching works
```

---

## Configuration Impact Diagram

```
Config Setting: ziggy.except=['admin.*']

                           ┌─────────────────┐
                           │   Route Registry│
                           │                 │
    Routes Registered      │  admin.users ──┤─→ Dispatcher ─→ Controller ─→ 200 OK
    (unaffected)           │  posts.index ──┤
                           │                 │
                           └────────┬────────┘
                                    │
                          READ-ONLY │
                                    ▼
                           ┌──────────────────┐
                           │  Ziggy::__init   │
                           │  Cache ALL routes│
                           └────────┬─────────┘
                                    │
                          MEMORY    │
                          ONLY      ├─ admin.users
                                    ├─ posts.index
                                    └─ ...
                                    │
                                    ▼
                           ┌──────────────────┐
                           │ toArray()        │
                           │ Call applyFilter │
                           └────────┬─────────┘
                                    │
                          APPLY     ├─ Read config.except
                          FILTERS   ├─ Match patterns
                                    ├─ Remove matching routes
                                    └─ Return subset
                                    │
                        ┌───────────┴─────────────┐
                        │                         │
                        ▼                         ▼
                ┌──────────────┐         ┌──────────────────┐
                │ Frontend JS  │         │ Backend (PHP)    │
                ├──────────────┤         ├──────────────────┤
                │ Ziggy.routes │         │ route() helper   │
                │              │         │                  │
                │ admin → null │         │ admin → works ✅ │
                │ posts → {...}│         │ posts → works ✅ │
                │              │         │                  │
                │ route() fn:  │         │ Dispatcher:      │
                │ blocked ✅   │         │ finds all ✅     │
                └──────────────┘         └──────────────────┘


SUMMARY:
Config filters apply ONLY at the JSON serialization boundary.
Everything downstream (frontend) sees filtered routes.
Everything upstream/outside (backend) remains unaffected.
```

---

## Request Dispatch Flow (Backend Unaffected)

```
┌───────────────────────────────────────────────────────────┐
│              HTTP Request: GET /admin/users                │
└─────────────────────────┬─────────────────────────────────┘
                          │
        ┌─────────────────▼─────────────────┐
        │   Laravel Kernel                  │
        │   Bootstrap Application           │
        └─────────────────┬─────────────────┘
                          │
        ┌─────────────────▼─────────────────┐
        │   Service Providers Booted        │
        │   (including ZiggyServiceProvider)│
        │   But: Ziggy not created yet     │
        └─────────────────┬─────────────────┘
                          │
        ┌─────────────────▼─────────────────┐
        │   Pipeline: Before Middleware     │
        │   (Headers, etc.)                 │
        └─────────────────┬─────────────────┘
                          │
        ┌─────────────────▼─────────────────────────────┐
        │   Route Matching                              │
        │                                               │
        │   Request URI: /admin/users                   │
        │   Uses: app('router')->getRoutes()            │
        │   (Contains ALL routes)                       │
        │                                               │
        │   Matches: admin.users route                  │
        │   (Ziggy didn't remove it - it's here)        │
        │                                               │
        │   Returns: Route instance                     │
        └─────────────────┬─────────────────────────────┘
                          │
        ┌─────────────────▼─────────────────────────────┐
        │   Middleware Processing                       │
        │   (auth, csrf, role:admin, etc.)              │
        │                                               │
        │   Middleware stack executes                   │
        │   (Ziggy filters don't affect this)           │
        │                                               │
        │   Request → Middleware → Next → ...           │
        └─────────────────┬─────────────────────────────┘
                          │
        ┌─────────────────▼─────────────────────────────┐
        │   Controller Dispatch                         │
        │                                               │
        │   Calls: AdminUserController@index            │
        │   Executes: Controller logic                  │
        │   Returns: Response object                    │
        └─────────────────┬─────────────────────────────┘
                          │
        ┌─────────────────▼─────────────────────────────┐
        │   Response Processing                         │
        │                                               │
        │   Headers set                                 │
        │   Content rendered                           │
        │   (This is when @routes directive runs)       │
        │   (This is when Ziggy filtering happens)      │
        │                                               │
        │   But response already determined!            │
        │   Ziggy filtering is just HTML                │
        └─────────────────┬─────────────────────────────┘
                          │
        ┌─────────────────▼─────────────────────────────┐
        │   HTTP Response: 200 OK                       │
        │   With:                                       │
        │   - Controller content                        │
        │   - @routes filtered Ziggy object             │
        │   - Other page content                        │
        └─────────────────┬─────────────────────────────┘
                          │
        ┌─────────────────▼─────────────────────────────┐
        │   Browser Receives Response                   │
        │   - Page displays                             │
        │   - JS loads with Ziggy.routes                │
        │   - (admin.users excluded from JS only)       │
        └─────────────────┬─────────────────────────────┘
                          │
                          ▼
                       ✅ SUCCESS

┌─────────────────────────────────────────────────────────┐
│ KEY POINTS:                                             │
│                                                         │
│ ✓ Route matching uses ALL routes (Ziggy unaffected)    │
│ ✓ Middleware executes normally (Ziggy unaffected)      │
│ ✓ Controller runs normally (Ziggy unaffected)          │
│ ✓ Response determined before Ziggy filtering           │
│ ✓ Ziggy filtering only affects HTML output             │
│ ✓ Request completes successfully                       │
│                                                         │
│ Therefore: Backend completely unaffected by filtering  │
└─────────────────────────────────────────────────────────┘
```

---

## Configuration State Diagram

```
Config File: config/ziggy.php

┌────────────────────────────────────────────────┐
│ Config Initialization                          │
├────────────────────────────────────────────────┤
│                                                │
│ 'except' => ['admin.*']                        │
│ 'only'   => null                               │
│ 'groups' => [...]                              │
│                                                │
└────────┬───────────────────────────────────────┘
         │
         │ During Ziggy instantiation
         │
         ├─ config()->has('ziggy.except') → true ✓
         ├─ config()->has('ziggy.only') → false ✓
         │
         └─ Therefore: Use except filter
            │
            └─ applyFilters() called
               │
               ├─ Checks config('ziggy.except')
               ├─ Gets: ['admin.*']
               └─ Calls: $this->filter(['admin.*'], false)
                  │
                  └─ false means: EXCLUDE matching
                     │
                     ├─ 'admin.users' matches 'admin.*' → REMOVE ✓
                     ├─ 'admin.config' matches 'admin.*' → REMOVE ✓
                     └─ 'posts.index' doesn't match → KEEP ✓


Alternative: 'only' => ['posts.*']

┌────────────────────────────────────────────────┐
│ Config Initialization                          │
├────────────────────────────────────────────────┤
│                                                │
│ 'only'   => ['posts.*']                        │
│ 'except' => null                               │
│                                                │
└────────┬───────────────────────────────────────┘
         │
         │ During Ziggy instantiation
         │
         ├─ config()->has('ziggy.only') → true ✓
         ├─ config()->has('ziggy.except') → false ✓
         │
         └─ Therefore: Use only filter
            │
            └─ applyFilters() called
               │
               ├─ Checks config('ziggy.only')
               ├─ Gets: ['posts.*']
               └─ Calls: $this->filter(['posts.*'])
                  │
                  └─ true means: INCLUDE only matching
                     │
                     ├─ 'posts.index' matches 'posts.*' → KEEP ✓
                     ├─ 'posts.show' matches 'posts.*' → KEEP ✓
                     └─ 'admin.users' doesn't match → REMOVE ✓


When BOTH are set (edge case):

┌────────────────────────────────────────────────┐
│ Config Initialization                          │
├────────────────────────────────────────────────┤
│                                                │
│ 'except' => ['admin.*']                        │
│ 'only'   => ['posts.*']                        │
│                                                │
└────────┬───────────────────────────────────────┘
         │
         │ During applyFilters()
         │
         ├─ config()->has('ziggy.except') → true
         ├─ config()->has('ziggy.only') → true
         │
         └─ Therefore: IGNORE BOTH, use all routes
            │
            └─ Returns: $this->routes (unfiltered)
               │
               └─ All routes included
```

---

## Verification Flow

```
To verify Ziggy filtering is working correctly:

Step 1: Check Frontend
┌─────────────────────────────────────┐
│ In browser console:                 │
│ > Object.keys(Ziggy.routes)         │
│                                     │
│ Expected: ['posts.index', 'home']  │
│ (no admin routes)                   │
│                                     │
│ > route('admin.users')              │
│ Expected: Error: Route not found    │
└─────────────────────────────────────┘

Step 2: Check Backend
┌─────────────────────────────────────┐
│ In PHP/artisan:                     │
│ > route('admin.users')              │
│                                     │
│ Expected: /admin/users (works!)    │
│                                     │
│ > get('/admin/users')               │
│                                     │
│ Expected: 200 OK                    │
└─────────────────────────────────────┘

Step 3: Check Config
┌─────────────────────────────────────┐
│ Verify config is set:               │
│                                     │
│ > config('ziggy.except')            │
│ Expected: ['admin.*']               │
│                                     │
│ > config('ziggy.only')              │
│ Expected: null                      │
└─────────────────────────────────────┘

If all three ✅:
└─ Filtering working correctly
   ├─ Frontend: Filtered ✓
   ├─ Backend: Unaffected ✓
   └─ Config: Correct ✓
```

---

## Summary Diagram

```
                    ONE DATA SOURCE
                         │
                    (Laravel Router)
                    [ALL routes]
                         │
         ┌───────────────┼───────────────┐
         │               │               │
         ▼               ▼               ▼
    REQUEST       ZIGGY JS        (Other uses)
    DISPATCH      GENERATION
         │               │
      [ALL              [ALL
     routes]           routes]
         │               │
         ├─ Match        ├─ Cache
         │               │
         ├─ Middleware   ├─ Filter
         │               │  (only here)
         ├─ Controller   │
         │               ├─ Serialize
         └─ 200 OK       │
                         └─ JSON
                              │
                              ├─ Browser
                              │ [Filtered
                              │  routes]
                              │
                              └─ route()
                                 JS func
```

---

## Key Architectural Insight

```
The Firewall Between Frontend & Backend

┌─────────────────────┐
│    Laravel Router   │
│   [ALL ROUTES]      │
└──────────┬──────────┘
           │
           ├─────────────────────────────┬─────────────────────────────┐
           │                             │                             │
           ▼ (Request Dispatch)          ▼ (Ziggy Reading)             ▼ (Other)
    ┌──────────────┐          ┌──────────────────┐          ┌──────────────┐
    │   Backend    │          │  Ziggy.cache     │          │   Other Uses │
    │  Routing     │          │ [ALL routes]     │          └──────────────┘
    │              │          │                  │
    │ Uses ALL     │          ├─ Unmodified
    │ routes       │          ├─ Read-only
    │              │          └─ Cached
    └──────────────┘
                               │
                               ▼
                         ┌──────────────┐
                         │ Serialization│
                         │ (toArray)    │
                         ├─ Apply filter
                         ├─ Subset result
                         └─ JSON output
                               │
                               ▼
                         ┌──────────────┐
                         │   Browser    │
                         │ [FILTERED]   │
                         └──────────────┘


FIREWALL LOCATION: toArray() / applyFilters()
This is where filtered data diverges from full data.
Everything before this point: uses all routes.
Everything after this point: uses filtered routes.
Therefore: Backend (before) unaffected by filtering (during/after).
```

This architectural separation is **absolute and guaranteed** by the code design.
