<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(PlatformSeeder::class);

        // Sample accounts exist only outside production and never use a fixed, guessable password:
        // the seeder prints generated credentials once, or reads DEV_SEED_PASSWORD from the environment.
        if (! app()->isProduction()) {
            $this->call(DevelopmentSeeder::class);
        }
    }
}
