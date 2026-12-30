<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Itsmurumba\Hostpinnacle\Models\HostpinnacleAccount;

return new class extends Migration
{
    /**
     * Widen api_key, because encrypted text can be longer than 255 characters, then encrypt the
     * rows that are still plain. Rows that are already encrypted are skipped, so it can run again.
     */
    public function up(): void
    {
        Schema::table($this->tableName(), function (Blueprint $table) {
            $table->text('api_key')->change();
        });

        $this->rewriteApiKeys(function (string $stored, string $plain): string {
            return $stored === $plain
                ? (new HostpinnacleAccount(['api_key' => $plain]))->getAttributes()['api_key']
                : $stored;
        });
    }

    /**
     * Put the plain values back, because older versions of the package can't read encrypted ones.
     */
    public function down(): void
    {
        $this->rewriteApiKeys(function (string $stored, string $plain): string {
            return $plain;
        });

        Schema::table($this->tableName(), function (Blueprint $table) {
            $table->string('api_key')->change();
        });
    }

    private function tableName(): string
    {
        return config('hostpinnacle.saas.table', 'hostpinnacle_accounts');
    }

    /**
     * Uses the query builder so that updated_at and model events are left alone.
     *
     * @param  callable(string, string): string  $rewrite  Given the stored and the plain value
     */
    private function rewriteApiKeys(callable $rewrite): void
    {
        DB::table($this->tableName())->select('id', 'api_key')->whereNotNull('api_key')
            ->chunkById(100, function ($rows) use ($rewrite) {
                foreach ($rows as $row) {
                    $value = $rewrite($row->api_key, (new HostpinnacleAccount())->fromEncryptedString($row->api_key));

                    if ($value !== $row->api_key) {
                        // Matching the old value keeps a key that was changed while this runs.
                        DB::table($this->tableName())
                            ->where('id', $row->id)
                            ->where('api_key', $row->api_key)
                            ->update(['api_key' => $value]);
                    }
                }
            });
    }
};
