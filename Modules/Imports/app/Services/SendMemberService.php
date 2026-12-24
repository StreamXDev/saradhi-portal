
<?php

namespace Modules\Imports\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class SendMemberService
{
    private string $api;

    public function __construct()
    {
        $this->api = rtrim(
            (string) config('app.new_portal.url'),
            '/'
        );
    }

    /**
     * Sending user details to the new portal.
     */
    public function createOrUpdateMember(array $request)
    {
        if (!config('app.new_portal.sync')) {
            return;
        }

        if (
            empty($this->api) ||
            !filter_var($this->api, FILTER_VALIDATE_URL) ||
            !parse_url($this->api, PHP_URL_HOST)
        ) {
            throw new RuntimeException(
                'New portal URL is missing or invalid. Check NEW_PORTAL_URL configuration.'
            );
        }

        $url = $this->api . '/migration/update/member';

        Http::post($url, $request);

        return true;
    }
}
