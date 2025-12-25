#!/bin/bash

# Ziggy Route Filtering Test Runner
# 
# This script provides easy commands to run the comprehensive test suite
# that verifies Ziggy's route filtering works correctly and doesn't affect
# backend routing.

set -e

SCRIPT_DIR="$( cd "$( dirname "${BASH_SOURCE[0]}" )" && pwd )"
TEST_FILE="tests/Unit/RouteFilteringBackendVerificationTest.php"

# Colors for output
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
NC='\033[0m' # No Color

# Display help
show_help() {
    echo -e "${BLUE}Ziggy Route Filtering Test Runner${NC}"
    echo ""
    echo "Usage: ./run-tests.sh [COMMAND]"
    echo ""
    echo "Commands:"
    echo -e "  ${GREEN}all${NC}                    Run all tests"
    echo -e "  ${GREEN}basic${NC}                  Run basic filtering tests"
    echo -e "  ${GREEN}backend${NC}                Run backend verification tests (CRITICAL)"
    echo -e "  ${GREEN}filters${NC}                Run different filter type tests"
    echo -e "  ${GREEN}cache${NC}                  Run cache behavior tests"
    echo -e "  ${GREEN}config${NC}                 Run configuration edge case tests"
    echo -e "  ${GREEN}json${NC}                   Run JSON serialization tests"
    echo -e "  ${GREEN}real-world${NC}             Run real-world scenario tests"
    echo -e "  ${GREEN}side-effects${NC}           Run side effect verification tests"
    echo -e "  ${GREEN}blade${NC}                  Run Blade directive tests"
    echo -e "  ${GREEN}edge-cases${NC}             Run edge case and regression tests"
    echo -e "  ${GREEN}verbose${NC}                Run all tests with verbose output"
    echo -e "  ${GREEN}debug${NC}                  Run all tests with debug output"
    echo -e "  ${GREEN}quick${NC}                  Run only the most important tests"
    echo -e "  ${GREEN}help${NC}                   Show this help message"
    echo ""
    echo "Examples:"
    echo "  ./run-tests.sh all"
    echo "  ./run-tests.sh backend"
    echo "  ./run-tests.sh verbose"
}

# Run all tests
run_all() {
    echo -e "${BLUE}Running all Ziggy route filtering tests...${NC}\n"
    php artisan test "$TEST_FILE"
}

# Run basic filtering tests
run_basic() {
    echo -e "${BLUE}Running basic filtering tests...${NC}\n"
    php artisan test "$TEST_FILE" --filter "filtering"
}

# Run backend verification tests (CRITICAL)
run_backend() {
    echo -e "${RED}Running CRITICAL backend verification tests...${NC}\n"
    php artisan test "$TEST_FILE" --filter "still_accessible|still_works|dispatcher|helper"
}

# Run filter type tests
run_filters() {
    echo -e "${BLUE}Running filter type tests...${NC}\n"
    php artisan test "$TEST_FILE" --filter "types|patterns|groups|negative"
}

# Run cache behavior tests
run_cache() {
    echo -e "${BLUE}Running cache behavior tests...${NC}\n"
    php artisan test "$TEST_FILE" --filter "cache|modified"
}

# Run configuration edge case tests
run_config() {
    echo -e "${BLUE}Running configuration edge case tests...${NC}\n"
    php artisan test "$TEST_FILE" --filter "edge_cases|both_only|empty|wildcard"
}

# Run JSON serialization tests
run_json() {
    echo -e "${BLUE}Running JSON serialization tests...${NC}\n"
    php artisan test "$TEST_FILE" --filter "json|serialization"
}

# Run real-world scenario tests
run_real_world() {
    echo -e "${BLUE}Running real-world scenario tests...${NC}\n"
    php artisan test "$TEST_FILE" --filter "real_world|internal|different|payload"
}

# Run side effect verification tests
run_side_effects() {
    echo -e "${BLUE}Running side effect verification tests...${NC}\n"
    php artisan test "$TEST_FILE" --filter "side_effects|does_not_affect"
}

# Run Blade directive tests
run_blade() {
    echo -e "${BLUE}Running Blade directive tests...${NC}\n"
    php artisan test "$TEST_FILE" --filter "blade"
}

# Run edge case and regression tests
run_edge_cases() {
    echo -e "${BLUE}Running edge case and regression tests...${NC}\n"
    php artisan test "$TEST_FILE" --filter "special|characters|numbers|nested"
}

# Run with verbose output
run_verbose() {
    echo -e "${BLUE}Running all tests with verbose output...${NC}\n"
    php artisan test "$TEST_FILE" -v
}

# Run with debug output
run_debug() {
    echo -e "${BLUE}Running all tests with debug output...${NC}\n"
    php artisan test "$TEST_FILE" --debug
}

# Run only the most important tests
run_quick() {
    echo -e "${YELLOW}Running quick tests (most important)...${NC}\n"
    echo "1. Basic filtering..."
    php artisan test "$TEST_FILE" --filter "excluded_via_except"
    echo ""
    echo "2. Backend still works..."
    php artisan test "$TEST_FILE" --filter "excluded_routes_are_still_accessible"
    echo ""
    echo "3. Backend helper works..."
    php artisan test "$TEST_FILE" --filter "backend_route_helper"
    echo ""
    echo "4. Middleware executes..."
    php artisan test "$TEST_FILE" --filter "middleware_executes"
    echo ""
    echo -e "${GREEN}Quick tests complete!${NC}"
}

# Main script logic
if [ $# -eq 0 ]; then
    show_help
    exit 0
fi

COMMAND="$1"

case "$COMMAND" in
    all)
        run_all
        ;;
    basic)
        run_basic
        ;;
    backend)
        run_backend
        ;;
    filters)
        run_filters
        ;;
    cache)
        run_cache
        ;;
    config)
        run_config
        ;;
    json)
        run_json
        ;;
    real-world)
        run_real_world
        ;;
    side-effects)
        run_side_effects
        ;;
    blade)
        run_blade
        ;;
    edge-cases)
        run_edge_cases
        ;;
    verbose)
        run_verbose
        ;;
    debug)
        run_debug
        ;;
    quick)
        run_quick
        ;;
    help)
        show_help
        ;;
    *)
        echo -e "${RED}Unknown command: $COMMAND${NC}"
        echo ""
        show_help
        exit 1
        ;;
esac
