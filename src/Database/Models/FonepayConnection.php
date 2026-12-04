<?php

declare(strict_types=1);

namespace Aansh\Fonepay\Database\Models;

use Aansh\Fonepay\Config\FonepayBaseUrl;
use Aansh\Fonepay\Exceptions\ConfigurationException;
use Aansh\Fonepay\Facades\Fonepay;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property string $id
 * @property string $name
 * @property string $label
 * @property string|null $bank_code
 * @property string|null $bank_name
 * @property string $username
 * @property string $password
 * @property string $terminal_id
 * @property string $base_url
 * @property string $base_path
 * @property string|null $private_key
 * @property string|null $public_key
 * @property string|null $private_key_path
 * @property string|null $public_key_path
 * @property string $payment_mode
 * @property string $qr_type
 * @property array<string, mixed>|null $settings
 * @property bool $is_active
 * @property bool $is_default
 * @property Carbon|null $last_tested_at
 * @property bool|null $last_test_ok
 * @property string|null $last_test_message
 * @property-read bool $has_private_key
 * @property-read bool $has_public_key
 */
class FonepayConnection extends Model
{
    protected $table = 'fonepay_connections';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'id',
        'name',
        'label',
        'bank_code',
        'bank_name',
        'username',
        'password',
        'terminal_id',
        'base_url',
        'base_path',
        'private_key',
        'public_key',
        'private_key_path',
        'public_key_path',
        'payment_mode',
        'qr_type',
        'settings',
        'is_active',
        'is_default',
        'last_tested_at',
        'last_test_ok',
        'last_test_message',
    ];

    protected $hidden = [
        'username',
        'password',
        'private_key',
        'public_key',
        'private_key_path',
        'public_key_path',
        'settings',
    ];

    /** @var list<string> */
    protected $appends = [
        'has_private_key',
        'has_public_key',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'encrypted',
            'private_key' => 'encrypted',
            'public_key' => 'encrypted',
            'settings' => 'array',
            'is_active' => 'boolean',
            'is_default' => 'boolean',
            'last_tested_at' => 'datetime',
            'last_test_ok' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(static function (self $connection): void {
            $connection->id ??= (string) Str::uuid();
        });

        static::saving(static function (self $connection): void {
            FonepayBaseUrl::validate((string) $connection->base_url);

            if ($connection->is_default && ! $connection->is_active) {
                throw new ConfigurationException('An inactive Fonepay connection cannot be the default.');
            }

            if ($connection->is_default) {
                static::query()
                    ->where('is_default', true)
                    ->where('id', '!=', $connection->getKey())
                    ->update(['is_default' => false]);

                return;
            }

            if ($connection->exists && $connection->getOriginal('is_default') && ! static::query()
                ->where('id', '!=', $connection->getKey())
                ->where('is_default', true)
                ->where('is_active', true)
                ->exists()) {
                throw new ConfigurationException('At least one active Fonepay default connection must remain configured.');
            }

            if (! $connection->exists && ! static::query()->where('is_default', true)->exists()) {
                if (! $connection->is_active) {
                    throw new ConfigurationException('An inactive Fonepay connection cannot become the default.');
                }

                $connection->is_default = true;
            }
        });

        static::updating(static function (self $connection): void {
            $fields = [
                'username',
                'password',
                'terminal_id',
                'base_url',
                'base_path',
                'private_key',
                'public_key',
                'private_key_path',
                'public_key_path',
                'payment_mode',
                'qr_type',
                'settings',
                'is_active',
            ];

            if (config('fonepay.driver') === 'database'
                && $connection->getOriginal('is_active')
                && $connection->isDirty($fields)) {
                Fonepay::forget($connection->name);
            }
        });

        static::deleting(static function (self $connection): void {
            if ($connection->is_default && ! $connection->is_active) {
                throw new ConfigurationException('An inactive default Fonepay connection cannot be deleted.');
            }

            if ($connection->is_default && ! static::query()
                ->where('id', '!=', $connection->getKey())
                ->where('is_default', true)
                ->where('is_active', true)
                ->exists()) {
                throw new ConfigurationException('The only default Fonepay connection cannot be deleted.');
            }

            if (config('fonepay.driver') === 'database' && $connection->is_active) {
                Fonepay::forget($connection->name);
            }
        });
    }

    public function getHasPrivateKeyAttribute(): bool
    {
        return $this->private_key !== null || $this->private_key_path !== null;
    }

    public function getHasPublicKeyAttribute(): bool
    {
        return $this->public_key !== null || $this->public_key_path !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function connectionConfig(): array
    {
        $settings = is_array($this->settings) ? $this->settings : [];

        return array_merge($settings, [
            'username' => $this->username,
            'password' => $this->password,
            'terminal_id' => $this->terminal_id,
            'base_url' => $this->base_url,
            'base_path' => $this->base_path,
            'private_key' => $this->private_key,
            'private_key_path' => $this->private_key_path,
            'public_key' => $this->public_key,
            'public_key_path' => $this->public_key_path,
            'payment_mode' => $this->payment_mode,
            'qr_type' => $this->qr_type,
        ]);
    }
}
