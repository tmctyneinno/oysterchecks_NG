<?php

namespace App\Http\Controllers;

use App\Jobs\ResendAddressWebhookJob;
use App\Models\AddressVerificationDetail;
use App\Services\Base;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class UpdateVerificationStatus extends Controller
{
    //

    public function __construct(
           public readonly Base $base
    )
    {
        
    }


    // public function resendWebhook()
    // {
    //     $client = new Client();
    //
    //       $token = $this->base->generateToken()['accessToken'];
    //          AddressVerificationDetail::where('status', 'IN_PROGRESS')
    //          ->chunk(100, function($ddresses) use ($token, $client){
    //         foreach($ddresses as $address){
    //         $customerRef = $address->reference_id;
    //
    //           $SS =   $client->request('post', "https://api.qoreid.com/v1/webhooks/collection/address?customerReference=$customerRef", [
    //                'headers' => [
    //                'accept' => 'application/json',
    //             'authorization' => "Bearer $token",
    //             'content-type' => 'application/json',
    //         ]
    //         ]);
    //         // dd(json_decode($SS->getBody(), true));
    //
    //     }
    //
    //          });
    //
    //
    // }

    public function resendWebhook()
    {
        // Only records still waiting on a result; finished ones don't need a resend.
        $count = ResendAddressWebhookJob::dispatchForOpenVerifications();

        return back()->with('message', "Webhook resend has been queued for {$count} in-progress address verification(s).");
    }
}
