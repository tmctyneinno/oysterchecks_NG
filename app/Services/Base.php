<?php 

namespace App\Services;
use GuzzleHttp\Client;
use Illuminate\Support\Facades\Cache;
class Base
{


    public function baseUrl($method, $url, $body, $token)
    {

 
        $client = new Client();
        $req =  $client->request($method, $url, [
            'headers' => [
                'accept' => 'application/json',
                'authorization' => "Bearer $token",
                'content-type' => 'application/json',
            ],
            'body' =>json_encode($body)
        ]);
      

        return $req->getBody();
    }



    /**
     * QoreID access token shared across requests/queued jobs. Tokens live ~2h;
     * cache for less so a job never picks up one that expires mid-flight.
     */
    public function cachedAccessToken(): string
    {
        return Cache::remember('qoreid_access_token', now()->addMinutes(50), function () {
            return $this->generateToken()['accessToken'];
        });
    }

    public function generateToken()
    {
        $url = 'https://api.qoreid.com/token';
        $secret = config('app.verifyMeSecret');
        $clientId = config('app.verifyMeClientId');
        $body = [
            'clientId' =>  $clientId,
            'secret' =>  $secret
        ];
 
        $client = new Client();
        $req = $client->request('POST', $url, [
            'body' => json_encode($body),
            'headers'=>[
                'accept' => 'application/json',
                'content-type' => 'application/json',
            ]
        ]);
        
        if($req)
        {
           return json_decode($req->getBody(), true);

        }
    }
}