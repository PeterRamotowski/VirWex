#!/bin/bash
# Script to run tests with cleaner output

cd "$(dirname "$0")/.." || exit 1

echo "Running tests..."
echo "=================================="
echo ""

php bin/phpunit tests/ --testdox --no-coverage 2>&1 | grep -v "^There were [0-9]* risky tests" | grep -v "^[0-9]*)" | grep -v "Test code or tested code did not remove its own error handlers" | grep -v "^$" | sed '/^\/.*\.php:[0-9]*$/d'

exit_code=${PIPESTATUS[0]}

echo ""
if [ $exit_code -eq 0 ]; then
    echo "✅ All scanner tests passed successfully!"
    echo ""
    echo "Scanner adapters may use custom error handlers internally which is expected behavior."
    echo "PHPUnit's 'risky test' warnings about error handlers can be safely ignored for these tests."
else
    echo "❌ Some tests failed. Exit code: $exit_code"
fi

exit $exit_code
