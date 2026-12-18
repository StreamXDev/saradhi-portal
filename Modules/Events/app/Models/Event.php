<?php

namespace Modules\Events\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Http;
use Nwidart\Modules\Facades\Module;

class Event extends Model
{

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'nid', 'title','description','start_date','end_date','start_time','end_time','location','thumb','cover'
    ];


    // Generating event qr code for Internal members 
    // Format: INT-[event_id]-[user_id]-[hash]
    public static function generateInternalQrKey(int $eventId, int $userId, $appKey = null)
    {
        $event = self::find($eventId);
        
        $isMigrationActive = Module::has('Migration') && Module::isEnabled('Migration');
        if($event?->nid && config('app.new_portal.sync') && $isMigrationActive){
            $user = User::find($userId);
            $url = config('app.new_portal.url').'migration/get/user-by-email';
            $response = Http::get($url, ['email' => $user->email]);
            if($response->ok()){
                $response = $response->json();
                $newUser = $response['data']['user'];
                $userId = $newUser->id;
            }
        }

        //$payload = "EVT-{$eventId}-USR-{$userId}";
        $payload = "E{$eventId}-U{$userId}";
        $appKey = $appKey ?? config('app.key');
        $hash = substr(hash_hmac('sha256', $payload, $appKey), 0, 8);
        
        return "{$payload}-{$hash}";
    }
}
