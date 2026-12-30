<?php

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Itsmurumba\Hostpinnacle\Facades\Hostpinnacle;
use Itsmurumba\Hostpinnacle\Models\HostpinnacleAccount;

beforeEach(function () {
    $this->artisan('migrate')->run();
});

function encryptApiKeyMigration(): object
{
    return require __DIR__ . '/../../database/migrations/2026_12_30_000000_encrypt_hostpinnacle_accounts_api_key.php';
}

/** Insert a row as an app on an older version would have stored it. */
function insertPlainHostpinnacleAccount(string $apiKey = 'plain-api-key'): int
{
    return DB::table('hostpinnacle_accounts')->insertGetId([
        'user_id' => 1,
        'api_key' => $apiKey,
        'sender_id' => 'SENDER',
        'username' => 'user',
        'password' => Crypt::encryptString('secret'),
        'base_url' => 'https://api.hostpinnacle.test',
        'updated_at' => '2026-01-01 00:00:00',
    ]);
}

function storedApiKey(int $id): string
{
    return DB::table('hostpinnacle_accounts')->where('id', $id)->value('api_key');
}

test('a saved api_key is encrypted in the database and readable on the model', function () {
    $account = HostpinnacleAccount::create([
        'api_key' => 'test-api-key',
        'sender_id' => 'SENDER',
        'username' => 'user',
        'password' => 'secret',
    ]);

    expect(Crypt::decryptString(storedApiKey($account->id)))->toBe('test-api-key')
        ->and($account->fresh()->api_key)->toBe('test-api-key');
});

test('api_key and password are left out of array and json output', function () {
    $account = new HostpinnacleAccount(['api_key' => 'test-api-key', 'password' => 'secret']);

    expect($account->toArray())->not->toHaveKeys(['api_key'])
        ->and($account->toArray())->not->toHaveKeys(['password'])
        ->and($account->toJson())->not->toContain('test-api-key');
});

test('a row that is still plain can be used to send, and is encrypted when the key changes', function () {
    Http::fake(['*' => Http::response(['status' => 'success'])]);
    $id = insertPlainHostpinnacleAccount();
    $account = HostpinnacleAccount::find($id);

    Hostpinnacle::for($account)->sendQuickSMS(['mobile' => '254700000000', 'msg' => 'Hi']);
    Http::assertSent(fn ($request) => $request->hasHeader('apikey', 'plain-api-key'));

    $account->update(['api_key' => 'new-api-key']);
    expect(Crypt::decryptString(storedApiKey($id)))->toBe('new-api-key');
});

test('the migration encrypts plain rows, can run twice and can be rolled back', function () {
    $migration = encryptApiKeyMigration();
    $migration->down();
    $id = insertPlainHostpinnacleAccount();

    $migration->up();
    $stored = storedApiKey($id);
    expect(Crypt::decryptString($stored))->toBe('plain-api-key')
        ->and(HostpinnacleAccount::find($id)->toCredentials()->getApiKey())->toBe('plain-api-key')
        ->and(DB::table('hostpinnacle_accounts')->value('updated_at'))->toBe('2026-01-01 00:00:00');

    $migration->up();
    expect(storedApiKey($id))->toBe($stored);

    $migration->down();
    expect(storedApiKey($id))->toBe('plain-api-key');
});

test('an api_key encrypted with another APP_KEY throws and is never treated as plain', function () {
    $other = new Encrypter(random_bytes(32), 'AES-256-CBC');
    $id = insertPlainHostpinnacleAccount($other->encryptString('test-api-key'));

    expect(fn () => HostpinnacleAccount::find($id)->toCredentials())->toThrow(DecryptException::class)
        ->and(fn () => encryptApiKeyMigration()->up())->toThrow(DecryptException::class);
});
