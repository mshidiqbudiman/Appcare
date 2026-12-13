<?php

namespace Database\Seeders;

use App\Models\{Category,Ticket,User};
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
        $priorities=['low','medium','high','critical']; $statuses=['open','in_progress','resolved','closed'];
        for ($i=1;$i<=30;$i++) {
            $status=$statuses[($i-1)%4]; $reporter=$users['reporter'][($i-1)%3]; $support=$users['support'][($i-1)%2];
            $ticket=Ticket::firstOrCreate(['ticket_number'=>sprintf('DEMO-%04d',$i)],['reporter_id'=>$reporter->id,'assigned_to'=>$status==='open'?null:$support->id,'category_id'=>$categories[($i-1)%6]->id,'title'=>"Fictional incident {$i}",'description'=>"Synthetic application support case {$i}.",'priority'=>$priorities[($i-1)%4],'status'=>$status,'resolved_at'=>in_array($status,['resolved','closed'])?now():null,'closed_at'=>$status==='closed'?now():null]);
            if (!$ticket->wasRecentlyCreated) continue;
            $ticket->logs()->create(['user_id'=>$reporter->id,'action'=>'created','notes'=>'Ticket created.','new_status'=>'open']);
            if ($status!=='open') {
                $ticket->logs()->create(['user_id'=>$support->id,'action'=>'assigned','notes'=>'Assigned to support.']);
                $ticket->logs()->create(['user_id'=>$support->id,'action'=>'status_changed','notes'=>'Investigation started.','previous_status'=>'open','new_status'=>'in_progress']);
            }
            if (in_array($status,['resolved','closed'])) {
                $ticket->resolution()->create(['root_cause'=>'Synthetic service configuration issue.','solution'=>'Synthetic configuration correction.','verification_notes'=>$status==='closed'?'Verified in test scenario.':null,'resolved_by'=>$support->id]);
                $ticket->logs()->create(['user_id'=>$support->id,'action'=>'status_changed','notes'=>'Resolution recorded.','previous_status'=>'in_progress','new_status'=>'resolved']);
            }
            if ($status==='closed') $ticket->logs()->create(['user_id'=>$support->id,'action'=>'status_changed','notes'=>'Verified in test scenario.','previous_status'=>'resolved','new_status'=>'closed']);
        }
    }
}
