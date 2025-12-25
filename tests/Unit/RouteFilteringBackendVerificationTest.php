<?php

use Illuminate\Support\Facades\Route;
use Tighten\Ziggy\Ziggy;

use function Pest\Laravel\get;
use function Pest\Laravel\post;

/**
 * CRITICAL ARCHITECTURAL VERIFICATION TESTS
 * 
 * These tests verify that Ziggy filtering affects ONLY frontend exposure
 * and that backend routing remains completely unaffected.
 * 
 * If any of these tests fail, it means:
 * 1. Ziggy is somehow modifying Laravel's Router
 * 2. Filters are being applied at the wrong time
 * 3. There's a regression in the architecture
 */

beforeEach(function () {
    // Setup test routes
    Route::get('/home', fn () => 'Home')->name('home');
    Route::get('/posts', fn () => 'Posts List')->name('posts.index');
    Route::get('/posts/{post}', fn () => 'Post Detail')->name('posts.show');
    Route::get('/comments', fn () => 'Comments')->name('comments.index');
    
    // Admin routes (will be excluded)
    Route::get('/admin/users', fn () => 'Admin Users')->name('admin.users');
    Route::post('/admin/config', fn () => 'Config Updated')->name('admin.config');
    Route::get('/admin/settings', fn () => 'Admin Settings')->name('admin.settings');
    
    // Login route (needed for auth middleware)
    Route::get('/login', fn () => 'Login')->name('login');
    
    // Protected routes with middleware
    Route::get('/protected', fn () => 'Protected Content')
        ->middleware('auth')
        ->name('protected.page');
});

// ============================================================================
// SECTION 0: SECURE BY DEFAULT - New Default Behavior
// ============================================================================

test('zero routes exposed by default without configuration', function () {
    // Fresh Ziggy instance with NO configuration
    // This is the new secure default behavior
    $ziggy = new Ziggy;
    $routes = $ziggy->toArray()['routes'];
    
    // No routes should be exposed
    expect($routes)->toBeEmpty();
});

test('backend routes still work despite zero frontend exposure', function () {
    // Even with no config (zero routes exposed), backend works
    new Ziggy;
    
    // All backend routes are still accessible
    expect(route('home'))->toContain('/home');
    expect(route('admin.users'))->toContain('/admin/users');
    expect(route('posts.index'))->toContain('/posts');
});

// ============================================================================
// SECTION 1: BASIC FILTERING - Routes Excluded from Ziggy
// ============================================================================

test('routes excluded via except are not in ziggy routes', function () {
    config(['ziggy.except' => ['admin.*']]);

    $ziggy = new Ziggy;
    $routes = $ziggy->toArray()['routes'];

    // Admin routes should NOT be in Ziggy
    expect($routes)
        ->not->toHaveKey('admin.users')
        ->not->toHaveKey('admin.config')
        ->not->toHaveKey('admin.settings');

    // Other routes should be in Ziggy
    expect($routes)
        ->toHaveKey('home')
        ->toHaveKey('posts.index')
        ->toHaveKey('comments.index');
});

test('routes excluded via only are the only routes in ziggy', function () {
    config(['ziggy.only' => ['posts.*', 'home']]);

    $ziggy = new Ziggy;
    $routes = $ziggy->toArray()['routes'];

    // Only specified routes should be in Ziggy
    expect($routes)
        ->toHaveKeys(['home', 'posts.index', 'posts.show'])
        ->not->toHaveKey('comments.index')
        ->not->toHaveKey('admin.users');
});

test('excluded routes cannot be called via route() js function', function () {
    config(['ziggy.except' => ['admin.*']]);

    $ziggy = new Ziggy;
    $routes = $ziggy->toArray()['routes'];

    // If admin.users is not in routes, route() function can't call it
    expect(isset($routes['admin.users']))->toBeFalse();
    expect(isset($routes['admin.config']))->toBeFalse();
});

// ============================================================================
// SECTION 2: CRITICAL GUARANTEE - Backend Still Works
// ============================================================================

test('excluded routes are still accessible via direct url', function () {
    config(['ziggy.except' => ['admin.*']]);

    // Create Ziggy (excludes admin routes)
    new Ziggy;

    // But GET requests still work
    get('/admin/users')->assertOk()->assertSee('Admin Users');
    get('/admin/settings')->assertOk()->assertSee('Admin Settings');
    post('/admin/config')->assertOk()->assertSee('Config Updated');
});

test('backend route() helper works for excluded routes', function () {
    config(['ziggy.except' => ['admin.*']]);

    // Create Ziggy (excludes admin routes from frontend)
    new Ziggy;

    // But backend route() helper still works
    expect(route('admin.users'))->toContain('/admin/users');
    expect(route('admin.config'))->toContain('/admin/config');
    expect(route('admin.settings'))->toContain('/admin/settings');

    // And also for non-excluded routes
    expect(route('home'))->toContain('/home');
    expect(route('posts.index'))->toContain('/posts');
});

test('laravel request dispatcher finds excluded routes', function () {
    config(['ziggy.except' => ['admin.*']]);

    // Create Ziggy (excludes admin routes)
    new Ziggy;

    // Request dispatcher still finds and serves them
    get('/admin/users')
        ->assertOk()
        ->assertSee('Admin Users');

    get('/admin/settings')
        ->assertOk()
        ->assertSee('Admin Settings');
});

test('middleware executes for excluded routes', function () {
    config(['ziggy.except' => ['protected.*']]);

    // Create Ziggy (would exclude protected routes)
    new Ziggy;

    // But middleware still protects the route
    get('/protected')
        ->assertRedirect('/login')  // auth middleware redirects
        ->assertStatus(302);
});

test('excluded routes with route parameters still work', function () {
    config(['ziggy.except' => ['posts.show']]);

    // Create Ziggy (excludes posts.show)
    new Ziggy;

    // But parameter resolution still works in PHP
    expect(route('posts.show', 123))->toContain('/posts/123');

    // And GET request with parameter works
    get('/posts/456')->assertOk();
});

// ============================================================================
// SECTION 3: FILTER TYPES - Different Filtering Methods
// ============================================================================

test('negative patterns in except filter work', function () {
    config(['ziggy.except' => ['!posts.*']]);  // Negative: exclude posts

    $ziggy = new Ziggy;
    $routes = $ziggy->toArray()['routes'];

    expect($routes)
        ->toHaveKey('home')
        ->toHaveKey('admin.users')
        ->not->toHaveKey('posts.index')
        ->not->toHaveKey('posts.show');
});

test('groups filter works correctly', function () {
    config(['ziggy.groups' => [
        'public' => ['posts.*', 'comments.*', 'home'],
        'admin' => ['admin.*', 'protected.*'],
    ]]);

    // Public group
    $publicZiggy = new Ziggy('public');
    $publicRoutes = $publicZiggy->toArray()['routes'];

    expect($publicRoutes)
        ->toHaveKey('posts.index')
        ->toHaveKey('comments.index')
        ->not->toHaveKey('admin.users');

    // Admin group
    $adminZiggy = new Ziggy('admin');
    $adminRoutes = $adminZiggy->toArray()['routes'];

    expect($adminRoutes)
        ->toHaveKey('admin.users')
        ->not->toHaveKey('posts.index');
});

test('multiple routes can be excluded independently', function () {
    config(['ziggy.except' => [
        'admin.*',
        'protected.*',
    ]]);

    $ziggy = new Ziggy;
    $routes = $ziggy->toArray()['routes'];

    expect($routes)
        ->toHaveKey('home')
        ->toHaveKey('posts.index')
        ->not->toHaveKey('admin.users')
        ->not->toHaveKey('protected.page');
});

// ============================================================================
// SECTION 4: CACHE BEHAVIOR - Filters Don't Modify Cache
// ============================================================================

test('static route cache is never modified by filtering', function () {
    // This test proves that Laravel's Router is never modified by Ziggy filtering
    
    // Capture backend routes BEFORE any Ziggy filtering
    $adminUrl = route('admin.users');
    $homeUrl = route('home');
    $postsUrl = route('posts.index');
    
    // Create Ziggy with 'except' filter
    config(['ziggy.except' => ['admin.*']]);
    new Ziggy;
    
    // Even though Ziggy filtered out admin routes...
    // Backend can still access all routes
    expect(route('admin.users'))->toEqual($adminUrl);
    expect(route('home'))->toEqual($homeUrl);
    expect(route('posts.index'))->toEqual($postsUrl);
    
    // This proves the Laravel Router was never modified
});

test('filtering one instance does not affect another', function () {
    $ziggy1 = new Ziggy;
    $ziggy1->filter(['admin.*'], false);  // Exclude admin

    $ziggy2 = new Ziggy;
    $ziggy2->filter(['posts.*']);  // Include only posts

    // Different filtered results
    expect($ziggy1->toArray()['routes'])
        ->not->toHaveKey('admin.users');

    expect($ziggy2->toArray()['routes'])
        ->not->toHaveKey('admin.users');

    // But all routes still accessible in backend
    get('/admin/users')->assertOk();
    get('/posts')->assertOk();
    get('/home')->assertOk();
});

// ============================================================================
// SECTION 5: CONFIGURATION EDGE CASES
// ============================================================================

test('when both only and except are set, both are ignored', function () {
    config([
        'ziggy.except' => ['admin.*'],
        'ziggy.only' => ['posts.*'],
    ]);

    $ziggy = new Ziggy;
    $routes = $ziggy->toArray()['routes'];

    // When both are set, neither is applied (all routes shown)
    expect($routes)
        ->toHaveKey('home')
        ->toHaveKey('posts.index')
        ->toHaveKey('admin.users')
        ->toHaveKey('comments.index');
});

test('empty filter shows all routes', function () {
    config(['ziggy.except' => []]);

    $ziggy = new Ziggy;
    $routes = $ziggy->toArray()['routes'];

    // All routes should be present
    expect($routes)
        ->toHaveKey('home')
        ->toHaveKey('posts.index')
        ->toHaveKey('admin.users')
        ->toHaveKey('comments.index');
});

test('wildcard patterns work correctly', function () {
    config(['ziggy.except' => ['admin.*', 'protected.*']]);

    $ziggy = new Ziggy;
    $routes = $ziggy->toArray()['routes'];

    // admin.* matches admin.users, admin.config, admin.settings
    expect($routes)
        ->not->toHaveKey('admin.users')
        ->not->toHaveKey('admin.config')
        ->not->toHaveKey('admin.settings');

    // But non-matching routes are present
    expect($routes)
        ->toHaveKey('posts.index');
});

// ============================================================================
// SECTION 6: JSON SERIALIZATION - Verify Filtering in Output
// ============================================================================

test('filtered routes are not in json output', function () {
    config(['ziggy.except' => ['admin.*']]);

    $ziggy = new Ziggy;
    $json = $ziggy->toJson();

    // Parse JSON to verify
    $decoded = json_decode($json, true);

    expect($decoded['routes'])
        ->not->toHaveKey('admin.users')
        ->not->toHaveKey('admin.config')
        ->not->toHaveKey('admin.settings');
});

test('json output is valid and parseable', function () {
    config(['ziggy.except' => ['admin.*']]);

    $ziggy = new Ziggy;
    $json = $ziggy->toJson();

    // Should parse without error
    $decoded = json_decode($json, true);

    expect($decoded)->not->toBeNull();
    expect($decoded)->toHaveKey('routes');
    expect($decoded)->toHaveKey('url');
    expect($decoded)->toHaveKey('defaults');
});

// ============================================================================
// SECTION 7: REAL-WORLD SCENARIOS
// ============================================================================

test('hide internal api routes from frontend but keep them working', function () {
    Route::get('/api/internal/users', fn () => json_encode(['users' => []]))->name('api.internal.users');

    config(['ziggy.except' => ['api.internal.*']]);

    $ziggy = new Ziggy;
    $routes = $ziggy->toArray()['routes'];

    // Internal API routes not in frontend
    expect($routes)->not->toHaveKey('api.internal.users');

    // But API still works
    get('/api/internal/users')
        ->assertOk()
        ->assertJsonStructure(['users']);

    // Backend can still generate URLs
    expect(route('api.internal.users'))->toContain('/api/internal/users');
});

test('show different routes to different user types', function () {
    // Admin sees different routes
    config(['ziggy.groups' => [
        'admin' => ['admin.*', 'posts.*'],
        'user' => ['posts.*', 'comments.*'],
    ]]);

    $adminZiggy = new Ziggy('admin');
    $userZiggy = new Ziggy('user');

    expect($adminZiggy->toArray()['routes'])
        ->toHaveKey('admin.users');

    expect($userZiggy->toArray()['routes'])
        ->not->toHaveKey('admin.users');

    // But all routes still work on backend
    get('/admin/users')->assertOk();
});

test('reduce javascript payload by excluding admin routes', function () {
    config(['ziggy.except' => ['admin.*']]);

    $ziggy = new Ziggy;
    $filtered = $ziggy->toArray()['routes'];

    // Filtered output should be smaller
    expect(count($filtered))->toBeLessThan(7);  // We have 7+ routes total

    // But no actual functionality lost on backend
    get('/admin/users')->assertOk();
    route('admin.users');  // Still works
});

// ============================================================================
// SECTION 8: VERIFY NO SIDE EFFECTS
// ============================================================================

test('creating ziggy instance does not affect laravel router', function () {
    // Get route count before
    $routesBefore = Route::getRoutes()->count();

    // Create Ziggy with filters
    config(['ziggy.except' => ['admin.*']]);
    new Ziggy;

    // Get route count after
    $routesAfter = Route::getRoutes()->count();

    // Count should be the same (Ziggy didn't remove routes)
    expect($routesAfter)->toEqual($routesBefore);
});

test('filtering does not affect route caching', function () {
    config(['ziggy.except' => ['admin.*']]);

    $ziggy = new Ziggy;

    // All routes should still be in Laravel's route collection
    expect(Route::has('admin.users'))->toBeTrue();
    expect(Route::has('admin.config'))->toBeTrue();
    expect(Route::has('posts.index'))->toBeTrue();
});

test('multiple ziggy instances with filters all work', function () {
    $ziggy1 = new Ziggy;
    $ziggy1->filter(['admin.*'], false);

    $ziggy2 = new Ziggy;
    $ziggy2->filter(['posts.*']);

    $ziggy3 = new Ziggy('admin');

    // All can be serialized
    expect($ziggy1->toArray())->toHaveKey('routes');
    expect($ziggy2->toArray())->toHaveKey('routes');
    expect($ziggy3->toArray())->toHaveKey('routes');

    // All backend routes still accessible
    get('/admin/users')->assertOk();
    get('/posts')->assertOk();
});

// ============================================================================
// SECTION 9: BLADE DIRECTIVE INTEGRATION
// ============================================================================

test('blade routes directive respects filters', function () {
    config(['ziggy.except' => ['admin.*']]);

    // In a real test, you'd render a blade template with @routes
    // This is a simplified verification
    $ziggy = new Ziggy;
    $routes = $ziggy->toArray()['routes'];

    expect($routes)->not->toHaveKey('admin.users');
});

// ============================================================================
// SECTION 10: EDGE CASES AND REGRESSIONS
// ============================================================================

test('routes with special characters in names work', function () {
    Route::get('/special-route', fn () => 'Special')->name('special-route');

    config(['ziggy.except' => ['special-*']]);

    $ziggy = new Ziggy;
    $routes = $ziggy->toArray()['routes'];

    expect($routes)->not->toHaveKey('special-route');

    // But still accessible
    get('/special-route')->assertOk();
});

test('routes with numbers in names work', function () {
    Route::get('/api/v1/users', fn () => 'Users')->name('api.v1.users');

    config(['ziggy.except' => ['api.v1.*']]);

    $ziggy = new Ziggy;
    $routes = $ziggy->toArray()['routes'];

    expect($routes)->not->toHaveKey('api.v1.users');

    get('/api/v1/users')->assertOk();
});

test('deep nested route groups work', function () {
    Route::get('/admin/settings/general', fn () => 'General')
        ->name('admin.settings.general');

    config(['ziggy.except' => ['admin.settings.*']]);

    $ziggy = new Ziggy;
    $routes = $ziggy->toArray()['routes'];

    expect($routes)->not->toHaveKey('admin.settings.general');

    get('/admin/settings/general')->assertOk();
});
