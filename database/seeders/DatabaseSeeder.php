<?php

namespace Database\Seeders;

use App\Services\FixedAdminService;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        app(FixedAdminService::class)->ensureFixedAdmin();
    }
}
