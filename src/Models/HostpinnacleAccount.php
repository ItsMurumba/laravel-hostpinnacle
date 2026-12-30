<?php

namespace Itsmurumba\Hostpinnacle\Models;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Itsmurumba\Hostpinnacle\HostpinnacleCredentials;

/**
 * Stored Hostpinnacle account (credentials) for SaaS multi-account usage.
 */
class HostpinnacleAccount extends Model
{
    /** @var string|null */
    protected $table;

    /** @var array<int, string> */
    protected $fillable = [
        'api_key',
        'sender_id',
        'username',
        'password',
        'base_url',
        'name',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'api_key' => 'encrypted',
        'password' => 'encrypted',
    ];

    /** @var array<int, string> */
    protected $hidden = [
        'api_key',
        'password',
    ];

    /**
     * Table name and owner key are read from config so mass assignment includes the owner column.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function __construct(array $attributes = [])
    {
        $this->table = config('hostpinnacle.saas.table', 'hostpinnacle_accounts');
        $ownerKey = config('hostpinnacle.saas.owner_key', 'user_id');
        if (! in_array($ownerKey, $this->fillable, true)) {
            $this->fillable = array_merge($this->fillable, [$ownerKey]);
        }
        parent::__construct($attributes);
    }

    /**
     * Owner of this account (e.g. User). Configure owner_model and owner_key in config.
     *
     * @return BelongsTo
     */
    public function owner(): BelongsTo
    {
        $key = config('hostpinnacle.saas.owner_key', 'user_id');
        $model = config('hostpinnacle.saas.owner_model', 'App\\Models\\User');

        return $this->belongsTo($model, $key);
    }

    /**
     * Decrypt a stored value. A value saved before encryption was added is returned as it is, so
     * sending works until the migration has run. An encrypted value that can't be read still throws.
     *
     * @param  string  $value
     * @return mixed
     * @throws DecryptException
     */
    public function fromEncryptedString($value)
    {
        try {
            return parent::fromEncryptedString($value);
        } catch (DecryptException $e) {
            $payload = json_decode(base64_decode($value), true);

            if (is_array($payload) && isset($payload['iv'], $payload['value'])) {
                throw $e;
            }

            return $value;
        }
    }

    /**
     * Convert this account to credentials for use with Hostpinnacle.
     */
    public function toCredentials(): HostpinnacleCredentials
    {
        return HostpinnacleCredentials::fromArray([
            'api_key' => $this->api_key,
            'sender_id' => $this->sender_id,
            'username' => $this->username,
            'password' => $this->password,
            'base_url' => $this->base_url,
        ]);
    }
}
