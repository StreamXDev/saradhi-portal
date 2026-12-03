<?php

namespace Modules\Imports\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Request;

class SendMemberService
{
    
    private $api;

    public function __construct(){
        $this->api = config('app.new_portal.url');
    }
    /**
     * Sending user details to the old portal
     */
    public function createOrUpdateMember(array $request)
    {
        if(!config('app.new_portal.sync')){
            return;
        }
        $url = $this->api.'migration/update/member';
        Http::post($url, $request);
        return true;
    }
}
