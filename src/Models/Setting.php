<?php

declare(strict_types=1);

namespace Atvardovsky\LaravelOpenAIDBTool\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Setting Model
 * 
 * Simple key-value storage for global package settings.
 * Used for persistent storage of schema file IDs and other configuration.
 * 
 * @property string $key Unique setting key
 * @property string|null $value Setting value
 * @property string $type Value type (string, json, integer, boolean)
 * @property string|null $description Human-readable description
 */
class Setting extends Model
{
    protected $table = 'db_tool_settings';

    protected $fillable = [
        'key',
        'value',
        'type',
        'description',
    ];

    /**
     * Get a setting value by key
     * 
     * @param string $key Setting key
     * @param mixed $default Default value if not found
     * @return mixed Setting value
     */
    public static function get(string $key, $default = null)
    {
        $setting = self::where('key', $key)->first();
        
        if (!$setting) {
            return $default;
        }

        return self::castValue($setting->value, $setting->type);
    }

    /**
     * Set a setting value
     * 
     * @param string $key Setting key
     * @param mixed $value Setting value
     * @param string $type Value type
     * @param string|null $description Optional description
     * @return void
     */
    public static function set(string $key, $value, string $type = 'string', ?string $description = null): void
    {
        $stringValue = self::valueToString($value, $type);

        self::updateOrCreate(
            ['key' => $key],
            [
                'value' => $stringValue,
                'type' => $type,
                'description' => $description,
            ]
        );
    }

    /**
     * Cast value from string to proper type
     * 
     * @param string|null $value String value
     * @param string $type Target type
     * @return mixed Casted value
     */
    private static function castValue(?string $value, string $type)
    {
        if ($value === null) {
            return null;
        }

        return match ($type) {
            'integer' => (int) $value,
            'boolean' => $value === '1' || $value === 'true',
            'json' => json_decode($value, true),
            default => $value,
        };
    }

    /**
     * Convert value to string for storage
     * 
     * @param mixed $value Value to convert
     * @param string $type Value type
     * @return string String representation
     */
    private static function valueToString($value, string $type): string
    {
        if ($value === null) {
            return '';
        }

        return match ($type) {
            'boolean' => $value ? '1' : '0',
            'json' => json_encode($value),
            default => is_scalar($value) ? (string) $value : json_encode($value),
        };
    }
}
