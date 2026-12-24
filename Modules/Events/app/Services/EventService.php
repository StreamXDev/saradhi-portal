<?php

namespace Modules\Events\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Events\Models\Event;
use Modules\Events\Models\EventParticipant;
use Modules\Events\Models\EventVolunteer;
use Illuminate\Support\Str;

class EventService
{
    public function storeEvent(Request $request, int $user_id)
    {
        try {
            $input = $request->all();

            $thumbName = null;
            $coverName = null;
            if(isset($request->thumb)){
                $thumbName = 'event_thumb_'.time().'.'.$request->thumb->extension(); 
                $request->thumb->storeAs('public/images/events', $thumbName);
                $input['thumb'] = $thumbName;
            }
            if(isset($request->cover)){
                $coverName = 'event_cover_'.time().'.'.$request->cover->extension(); 
                $request->cover->storeAs('public/images/events', $coverName);
                $input['cover'] = $coverName;
            }
            DB::beginTransaction();
            $event = Event::create([
                'title' => $input['title'],
                'description' => $input['description'],
                'start_date' => $input['start_date'],
                'end_date' => $input['end_date'],
                'start_time' => $input['start_time'],
                'end_time' => $input['end_time'],
                'location' => $input['location'],
                'thumb' => isset($input['thumb']) ? $input['thumb'] : null,
                'cover' => isset($input['cover']) ? $input['cover'] : null,
            ]);
            if(isset($input['volunteers']) && $input['volunteers'] !== null){
                $this->storeVolunteers($event, $input['volunteers'], $user_id);
            }
            DB::commit();
            return $event;
        } catch (\Exception $e) {
            return; 
        }
    }

    public function update()
    {

    }

    public function storeVolunteers(Event $event, array $data, int $user_id)
    {
        if(!$event) return;
        
        foreach($data as $volunteer){
            EventVolunteer::create([
                'event_id' => $event->id,
                'user_id' => (int)$volunteer, //volunteer user id
                'added_by' => $user_id,
                'added_on' => now()
            ]);
        };
        return;
    }

    public function storeInvitees(Request $request, int $user_id)
    {
        try {
            $packs = $request->integer('pack', 1);
            $bulk  = $request->boolean('bulk');

            $input = $request->all();

            $event = Event::where('id', $input['event_id'])->first();
            if(!$event){
                return;
            }

            DB::beginTransaction();
            if($bulk){
                EventParticipant::create([
                    'event_id' => $input['event_id'],
                    'type' => $input['type'],
                    'name' => $input['name'],
                    'company' => $input['company'],
                    'designation' => $input['designation'],
                    'unit' => $input['unit'],
                    //'qr_code_key' => Str::uuid()->toString(),
                    'pack_count' => $packs,
                    'created_by' => $user_id,
                ]);
            }else{
                for($i=1; $i <= $packs; $i++){
                    EventParticipant::create([
                        'event_id' => $input['event_id'],
                        'type' => $input['type'],
                        'name' => $input['name'],
                        'company' => $input['company'],
                        'designation' => $input['designation'],
                        'unit' => $input['unit'],
                        //'qr_code_key' => Str::uuid()->toString(),
                        'pack_count' => 1,
                        'created_by' => $user_id,
                    ]);
                }
            }
            DB::commit();
            return;
        } catch (\Exception $e){
            return;
        }
    }
}
