<?php

namespace Database\Seeders;

use App\Models\User;
// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Carbon\Carbon;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // User::factory(5)->create();

        $users = [
        // [
        //     'firstname' => 'Rayhan',
        //     'lastname' => 'Ganteng',
        //     'username' => '0',
        //     'email' => 'rayhan@simega.my.id',
        //     'email_verified_at' => Carbon::now(),
        //     'created_at' => Carbon::now(),
        //     'password' => Hash::make('12341234'),
        //     'role' => 'admin',
        //     'tier' => 'FREE'
        // ],
        [
            'firstname' => 'Rayhan',
            'lastname' => 'Ganteng',
            'username' => 'daniggerman',
            'email' => 'rayhan@simega.my.id',
            'email_verified_at' => Carbon::now(),
            'created_at' => Carbon::now(),
            'password' => Hash::make('12341234'),
            'role' => 'user',
            'tier' => 'FREE'
        ],
        // [
        //     'firstname' => 'Naura',
        //     'lastname' => 'Azzahra',
        //     'username' => 'nrazb007',
        //     'email' => 'naura@simega.my.id',
        //     'email_verified_at' => Carbon::now(),
        //     'created_at' => Carbon::now(),
        //     'password' => Hash::make('12341234'),
        //     'role' => 'admin',
        //     'tier' => 'FREE'
        // ],
        // [
        //     'firstname' => 'Eka',
        //     'lastname' => 'Dava',
        //     'username' => 'ekdv008',
        //     'email' => 'eka@simega.my.id',
        //     'email_verified_at' => Carbon::now(),
        //     'created_at' => Carbon::now(),
        //     'password' => Hash::make('12341234'),
        //     'role' => 'admin',
        //     'tier' => 'FREE'
        // ]
        ];

        DB::table('users')->insert($users);

        $this->call([
            PackageSeeder::class,
        ]);
    }
}