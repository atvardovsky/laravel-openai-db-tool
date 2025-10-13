<?php declare(strict_types=1);

namespace Atvardovsky\LaravelOpenAIDBTool\Masking;

use Atvardovsky\LaravelOpenAIDBTool\Contracts\PiiMaskerInterface;

/**
 * Phone Number PII Masking Strategy
 * 
 * Masks phone numbers while preserving the last 4 digits for utility.
 * Handles various phone number formats and international codes.
 * 
 * @package Atvardovsky\LaravelOpenAIDBTool\Masking
 * @author Arturo Vardovsky <atvardovsky@gmail.com>
 * @since 1.0.0
 * 
 * @api
 * @security Protects phone numbers while maintaining partial utility
 * 
 * Examples:
 * - +1234567890 → ******7890
 * - (555) 123-4567 → ******4567
 * - 555.123.4567 → ******4567
 * - +44 20 7946 0958 → ******0958
 */
class PhoneMasker implements PiiMaskerInterface
{
    /**
     * Mask a phone number
     * 
     * Extracts digits from the phone number and masks all but the last 4.
     * Preserves original formatting structure where possible.
     * 
     * @param string|null $value The phone number to mask
     * @return string|null The masked phone number
     * 
     * @security Masks phone digits while preserving last 4 for utility
     */
    public function mask(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return $value;
        }

        // Extract all digits from the phone number
        $digits = preg_replace('/[^0-9]/', '', $value);
        
        if (strlen($digits) < 4) {
            // Too short to be a valid phone number, mask everything
            return str_repeat('*', strlen($value));
        }
        
        // Get the last 4 digits
        $lastFour = substr($digits, -4);
        
        // Count how many digits to mask
        $digitsToMask = strlen($digits) - 4;
        
        // Replace digits in original string with asterisks, keeping last 4
        $masked = $value;
        $digitCount = 0;
        
        for ($i = 0; $i < strlen($value); $i++) {
            if (ctype_digit($value[$i])) {
                $digitCount++;
                if ($digitCount <= $digitsToMask) {
                    $masked[$i] = '*';
                }
            }
        }
        
        return $masked;
    }
    
    /**
     * Get the masking strategy type
     * 
     * @return string Strategy type identifier
     */
    public function getType(): string
    {
        return 'phone';
    }
}
