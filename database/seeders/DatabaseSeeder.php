<?php

namespace Database\Seeders;

use App\Models\{Category,User};
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $password=env('APPCARE_SEED_PASSWORD');
        if (!$password || strlen($password)<12) throw new RuntimeException('Set APPCARE_SEED_PASSWORD to at least 12 characters before seeding.');
        $users=[];
        foreach (['admin'=>1,'support'=>2,'reporter'=>3] as $role=>$count) for ($i=1;$i<=$count;$i++) {
            $users[$role][]=User::updateOrCreate(['email'=>"{$role}{$i}@example.test"],['name'=>ucfirst($role)." {$i}",'role'=>$role,'password'=>Hash::make($password)]);
            $users[$role][array_key_last($users[$role])]->roles()->syncWithoutDetaching(\App\Models\Role::where('name',$role)->value('id'));
        }
        $categories=[];
        foreach (['Database Connection','API Integration','Authentication','Data Synchronization','Application Performance','Application Error'] as $name) $categories[]=Category::firstOrCreate(['name'=>$name],['description'=>"Fictional {$name} incidents."]);
        $this->call(KnowledgeDemoSeeder::class);
        $this->call(TicketDemoSeeder::class);
    }
}
