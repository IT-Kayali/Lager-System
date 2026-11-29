<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('username', 40)
                ->nullable()
                ->unique()
                ->after('name');

            $table->string('email', 255)
                ->nullable()
                ->change();
        });

        $used = [];

        DB::table('users')
            ->select(['id', 'name', 'email'])
            ->orderBy('id')
            ->chunkById(100, function ($users) use (&$used): void {
                foreach ($users as $user) {
                    $source = Str::before(
                        (string) $user->email,
                        '@'
                    );

                    if ($source === '') {
                        $source = (string) $user->name;
                    }

                    $base = Str::lower(Str::ascii($source));

                    $base = preg_replace(
                        '/[^a-z0-9._-]+/',
                        '-',
                        $base
                    );

                    $base = trim($base, '._-');
                    $base = substr($base, 0, 40);

                    if (strlen($base) < 2) {
                        $base = 'user-'.$user->id;
                    }

                    $username = $base;
                    $counter = 2;

                    while (isset($used[$username])) {
                        $suffix = '-'.$counter++;

                        $username = substr(
                            $base,
                            0,
                            40 - strlen($suffix)
                        ).$suffix;
                    }

                    $used[$username] = true;

                    DB::table('users')
                        ->where('id', $user->id)
                        ->update([
                            'username' => $username,
                            'remember_token' => null,
                        ]);
                }
            });
    }

    public function down(): void
    {
        if (DB::table('users')->whereNull('email')->exists()) {
            throw new \RuntimeException(
                'Rollback nicht möglich: Es existieren Benutzer ohne E-Mail-Adresse.'
            );
        }

        Schema::table('users', function (Blueprint $table) {
            $table->string('email', 255)
                ->nullable(false)
                ->change();

            $table->dropUnique(['username']);
            $table->dropColumn('username');
        });
    }
};
