#!/bin/bash

echo "Laravel OpenAI DB Tool Package Validation"
echo "========================================"

# Check if all required files exist
required_files=(
    "composer.json"
    "src/DBToolServiceProvider.php"
    "src/QueryService.php"
    "config/db_tool.php"
    "tests/TestCase.php"
    "tests/QueryServiceTest.php"
    "phpunit.xml"
    "README.md"
    "LICENSE"
    "CHANGELOG.md"
)

echo "Checking required files..."
all_files_exist=true

for file in "${required_files[@]}"; do
    if [ -f "$file" ]; then
        echo "✓ $file"
    else
        echo "✗ $file (missing)"
        all_files_exist=false
    fi
done

echo ""

# Check if composer.json is valid JSON
if [ -f "composer.json" ]; then
    if python3 -m json.tool composer.json > /dev/null 2>&1; then
        echo "✓ composer.json is valid JSON"
    else
        echo "✗ composer.json is invalid JSON"
        all_files_exist=false
    fi
fi

# Check PHP syntax
if command -v php >/dev/null 2>&1; then
    echo "Checking PHP syntax..."
    php_files=$(find src tests -name "*.php" 2>/dev/null)
    for file in $php_files; do
        if php -l "$file" > /dev/null 2>&1; then
            echo "✓ $file syntax OK"
        else
            echo "✗ $file syntax error"
            all_files_exist=false
        fi
    done
else
    echo "! PHP not available for syntax checking"
fi

echo ""

if [ "$all_files_exist" = true ]; then
    echo "✓ Package structure validation PASSED"
    echo ""
    echo "Package is ready for:"
    echo "- Composer installation"
    echo "- Laravel integration" 
    echo "- PHPUnit testing"
    echo "- OpenAI tool registration"
else
    echo "✗ Package structure validation FAILED"
    exit 1
fi
