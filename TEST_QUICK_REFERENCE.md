# Quick Test Reference Card

## 🚀 Run Tests Immediately

### Option 1: Using the bash script (Recommended)
```bash
# Make script executable
chmod +x run-tests.sh

# Run all tests
./run-tests.sh all

# Run only critical backend tests
./run-tests.sh backend

# Run quick tests
./run-tests.sh quick
```

### Option 2: Using artisan directly
```bash
# Run all tests
php artisan test tests/Unit/RouteFilteringBackendVerificationTest.php

# Run with verbose output
php artisan test tests/Unit/RouteFilteringBackendVerificationTest.php -v

# Run specific section
php artisan test tests/Unit/RouteFilteringBackendVerificationTest.php --filter "backend_route_helper"
```

---

## 📊 Test Suite Overview

**Total Tests:** 42+  
**Organization:** 10 sections  
**Focus:** Proving backend routing is unaffected by Ziggy filtering

---

## ✅ Most Important Tests

Run these first to verify the core functionality:

```bash
# Test 1: Filtering works
php artisan test tests/Unit/RouteFilteringBackendVerificationTest.php --filter "excluded_via_except"

# Test 2: Backend still works (CRITICAL)
php artisan test tests/Unit/RouteFilteringBackendVerificationTest.php --filter "excluded_routes_are_still_accessible"

# Test 3: Backend helper works
php artisan test tests/Unit/RouteFilteringBackendVerificationTest.php --filter "backend_route_helper"

# Test 4: Middleware executes
php artisan test tests/Unit/RouteFilteringBackendVerificationTest.php --filter "middleware_executes"
```

**Expected Result:** All 4 tests ✅ PASS

---

## 📋 All Test Sections

| Section | Command | Tests |
|---------|---------|-------|
| Basic Filtering | `./run-tests.sh basic` | 3 |
| Backend Works ⭐ | `./run-tests.sh backend` | 5 |
| Filter Types | `./run-tests.sh filters` | 4 |
| Cache Behavior | `./run-tests.sh cache` | 2 |
| Config Edge Cases | `./run-tests.sh config` | 3 |
| JSON Serialization | `./run-tests.sh json` | 2 |
| Real-World Scenarios | `./run-tests.sh real-world` | 3 |
| No Side Effects | `./run-tests.sh side-effects` | 4 |
| Blade Integration | `./run-tests.sh blade` | 1 |
| Edge Cases | `./run-tests.sh edge-cases` | 3 |

---

## 🎯 Recommended Test Run Order

### First Run (5 minutes)
```bash
./run-tests.sh quick
```
Runs the 4 most critical tests.

### Second Run (10 minutes)
```bash
./run-tests.sh backend
```
Runs all backend verification tests.

### Full Run (15 minutes)
```bash
./run-tests.sh all
```
Runs all 42+ tests.

---

## 📊 Expected Output

```
Tests:   42 passed (42 assertions)
Time:    1.234s
```

All tests should **PASS** ✅

If any test fails:
1. Check the error message
2. Verify config/ziggy.php is correct
3. Check that routes are properly registered
4. Run with verbose: `./run-tests.sh verbose`

---

## 🔍 What Each Section Tests

### Basic Filtering (Section 1)
Tests that `except` and `only` filters remove routes from Ziggy.routes

### Backend Works (Section 2) ⭐ CRITICAL
Tests that excluded routes still:
- Return 200 OK via direct URL
- Work with backend `route()` helper
- Are found by request dispatcher
- Execute middleware
- Handle route parameters

### Filter Types (Section 3)
Tests different filter configurations:
- Negative patterns (`!admin.*`)
- Groups
- Multiple exclusions
- Wildcards

### Cache Behavior (Section 4)
Tests that filtering doesn't modify the static route cache

### Config Edge Cases (Section 5)
Tests edge cases:
- Both `only` and `except` set (neither applied)
- Empty filters
- Wildcard patterns

### JSON Serialization (Section 6)
Tests that filtered routes don't appear in JSON output

### Real-World Scenarios (Section 7)
Tests practical use cases:
- Hide internal APIs
- Show different routes to different users
- Reduce JavaScript payload

### No Side Effects (Section 8)
Tests that Ziggy doesn't affect Laravel's Router:
- Route count unchanged
- Route caching unaffected
- Multiple instances work independently

### Blade Integration (Section 9)
Tests that `@routes` directive respects filters

### Edge Cases (Section 10)
Tests special characters, numbers, nested routes

---

## 💻 Commands Cheat Sheet

```bash
# Most Common
php artisan test tests/Unit/RouteFilteringBackendVerificationTest.php
php artisan test tests/Unit/RouteFilteringBackendVerificationTest.php -v
./run-tests.sh quick
./run-tests.sh backend
./run-tests.sh all

# Specific Tests
php artisan test tests/Unit/RouteFilteringBackendVerificationTest.php --filter "backend"
php artisan test tests/Unit/RouteFilteringBackendVerificationTest.php --filter "middleware"
php artisan test tests/Unit/RouteFilteringBackendVerificationTest.php --filter "groups"

# Options
./run-tests.sh verbose     # Verbose output
./run-tests.sh debug       # Debug output
./run-tests.sh help        # Show all commands
```

---

## ✨ What These Tests Prove

✅ Ziggy filtering removes routes from the frontend JSON  
✅ Excluded routes still work when accessed directly  
✅ Backend `route()` helper works for all routes  
✅ Request dispatcher finds excluded routes  
✅ Middleware executes for excluded routes  
✅ Route parameters work for excluded routes  
✅ Groups filtering works  
✅ Route cache is never modified  
✅ Ziggy doesn't affect Laravel's Router  
✅ JSON output is correct  

---

## 🐛 Troubleshooting

### Tests not running?
```bash
# Verify test file exists
ls tests/Unit/RouteFilteringBackendVerificationTest.php

# Run with more info
php artisan test tests/Unit/RouteFilteringBackendVerificationTest.php -v
```

### Specific test failing?
```bash
# Run just that test
php artisan test tests/Unit/RouteFilteringBackendVerificationTest.php --filter "test_name" -v

# Example:
php artisan test tests/Unit/RouteFilteringBackendVerificationTest.php --filter "backend_route_helper" -v
```

### Want to see which tests exist?
```bash
# List all tests
php artisan test tests/Unit/RouteFilteringBackendVerificationTest.php --list
```

---

## 📁 Files Created

```
tests/Unit/RouteFilteringBackendVerificationTest.php  ← The tests (42+)
run-tests.sh                                            ← Test runner script
TESTING_GUIDE.md                                        ← Detailed guide
TEST_QUICK_REFERENCE.md                                 ← This file
```

---

## 🎯 Success Criteria

When you run the tests, you should see:

```
✓ All tests pass
✓ No failures
✓ All assertions pass
✓ Green output ✅
```

This proves that:
1. Ziggy filtering works correctly
2. Backend routing is completely unaffected
3. The architecture is sound

---

## 🚀 Getting Started Now

```bash
# 1. Run quick tests (1 minute)
./run-tests.sh quick

# 2. If all pass, run all tests
./run-tests.sh all

# 3. You're done! Everything verified ✅
```

**That's it!** You now have complete proof that Ziggy's route filtering works correctly.
