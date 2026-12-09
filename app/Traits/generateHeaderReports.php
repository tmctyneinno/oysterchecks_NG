<?php

namespace App\Traits;
use App\Models\User;
use App\Models\BusinessVerification;
use App\Models\FieldInput;
use App\Models\BusinessVerificationDetail;
use App\Models\Verification;
use App\Models\IdentityVerificationDetail;
use App\Models\Wallet;
use App\Models\IdentityVerification;
use App\Models\AddressVerification;
use App\Models\AddressVerificationDetail;
use App\Models\States;
use App\Traits\sandbox;
use Illuminate\Support\Facades\DB;
use App\Support\AddressStatus;
use Vinkla\Hashids\Facades\Hashids;

Trait generateHeaderReports
{
    use sandbox;


public function generateHeaderReports($slug){
    $user = User::where('id', auth()->user()->id)->first();
    $slug = Verification::where(['slug' => $slug->slug])->first();
    $data['slug'] = Verification::where(['slug' => $slug->slug])->first();
    $data['success'] = BusinessVerification::where(['status'=>'successful', 'verification_id'=>$slug->id, 'user_id'=> $user->id])->get();
    $data['failed'] = BusinessVerification::where(['status'=>'failed', 'verification_id'=>$slug->id, 'user_id'=> $user->id])->get();
    $data['pending'] = BusinessVerification::where(['status'=>'pending', 'verification_id'=>$slug->id, 'user_id'=> $user->id])->get();
    $data['fields'] = FieldInput::where(['slug'=>$slug->slug])->get();
    $data['wallet']= Wallet::where('user_id', $user->id)->first();
   // $data['verified'] = BusinessVerificationDetail::where(['user_id'=>auth()->user()->id, 'slug'=>$slug->slug])->latest()->first();           
    $data['logs'] = BusinessVerification::where(['user_id' => $user->id, 'verification_id'=>$slug->id])->latest()->get();
    return $data;
}

    public function generateIdentityReport($slug){
        $user = auth()->user();;
        $data['slug'] = Verification::where('slug', $slug->slug)->first();
        $data['success'] = IdentityVerification::where(['status'=>'successful', 'verification_id'=>$slug->id, 'user_id'=> $user->id])->get();
        $data['failed'] = IdentityVerification::where(['status'=>'failed', 'verification_id'=>$slug->id, 'user_id'=> $user->id])->get();
        $data['pending'] = IdentityVerification::where(['status'=>'pending', 'verification_id'=>$slug->id, 'user_id'=> $user->id])->get();
        $data['fields'] = FieldInput::where(['slug'=>$slug->slug])->get();
        $data['wallet']= Wallet::where('user_id', $user->id)->first();
       // $data['verified'] = IdentityVerificationDetail::where(['user_id'=>auth()->user()->id, 'slug'=>$slug->slug])->latest()->first();           
        $data['logs'] = IdentityVerification::where(['user_id' => $user->id, 'verification_id'=>$slug->id])->latest()->get(); 
        return $data;
    }

    public function generateAddressReport($slug){

        $user = User::where('id', auth()->user()->id)->first();
        $slug = Verification::where(['slug' => $slug])->first();
        $address_verifications = AddressVerification::where(['user_id' => $user->id, 'verification_id'=>$slug->id, 'is_sandbox' => $this->sandbox()])->latest()->get();
   
        foreach($address_verifications as $address) 
        {
            $address->hashid = encodeId($address->id);
        }
        // dd($address_verifications[0]?->user_id);

        $data['verifications'] = $address_verifications;
        $slug->hashid =  encodeId($slug->id);
        $data['slug'] = $slug;
        $data['all'] = $data['IN_PROGRESS'] = $data['pending'] = $data['completed'] = $data['cancelled'] = 0;
        if(count($address_verifications) > 0){
            $data['address_verifications'] = $address_verifications->load('addressVerificationDetail');

            // Same scope as the table: this user, this verification type, current sandbox mode.
            $sandbox = $this->sandbox();
            $scoped = function () use ($user, $slug, $sandbox) {
                return AddressVerificationDetail::whereHas('addressVerification', function ($query) use ($user, $slug, $sandbox) {
                    $query->where('user_id', $user->id)
                        ->where('verification_id', $slug->id)
                        ->where('is_sandbox', $sandbox);
                });
            };
            // Statuses are stored in mixed case (legacy "completed" vs QoreID "COMPLETED").
            $withStatus = function (array $statuses) use ($scoped) {
                return $scoped()->whereIn(DB::raw('UPPER(status)'), $statuses)->count();
            };

            $data['all'] = $scoped()->count();
            $data['IN_PROGRESS'] = $withStatus(AddressStatus::RAW_IN_PROGRESS);
            $data['pending'] = $withStatus(AddressStatus::RAW_PENDING);
            $data['completed'] = $withStatus(array_merge(AddressStatus::RAW_COMPLETED, AddressStatus::RAW_LEGACY_NOT_VERIFIED));
            $data['cancelled'] = $withStatus(AddressStatus::RAW_CANCELLED);
        }

        $data['fields'] = FieldInput::where(['slug'=>'candidate'])->get();
        $data['states'] = States::get();
        $data['wallet']= Wallet::where('user_id', $user->id)->first();
    return $data;   
    }

    public function generateCreateCandidateData($slug){
        $user = User::where('id', auth()->user()->id)->first();
        $slug = Verification::where(['slug' => $slug])->first();
        $slug->hashid = encodeId($slug->id);
        $data['slug'] = $slug;
        // $data['success'] = AddressVerification::where(['status'=>'successful', 'verification_id'=>$slug->id, 'user_id'=> $user->id])->get();
        // $data['failed'] = AddressVerification::where(['status'=>'failed', 'verification_id'=>$slug->id, 'user_id'=> $user->id])->get();
        // $data['pending'] = AddressVerification::where(['status'=>'pending', 'verification_id'=>$slug->id, 'user_id'=> $user->id])->get();
        $data['fields'] = FieldInput::where(['slug'=>'candidate'])->get();
        $data['wallet']= Wallet::where('user_id', $user->id)->first();
    //    $data['logs'] = AddressVerification::where(['user_id' => $user->id, 'verification_id'=>$slug->id])->latest()->get();
    return $data;   
    }

    public function generateAddressReportVerify($slug){
        $user = User::where('id', auth()->user()->id)->first();
        $slug = Verification::where(['slug' => $slug])->first();
        $slug->hashid = encodeId($slug->id);
        $data['slug'] = $slug;
        // $data['success'] = AddressVerification::where(['status'=>'successful', 'verification_id'=>$slug->id, 'user_id'=> $user->id])->get();
        // $data['failed'] = AddressVerification::where(['status'=>'failed', 'verification_id'=>$slug->id, 'user_id'=> $user->id])->get();
        // $data['pending'] = AddressVerification::where(['status'=>'pending', 'verification_id'=>$slug->id, 'user_id'=> $user->id])->get();
        $data['fields'] = FieldInput::where(['slug'=>$slug->slug])->get();
        $data['wallet']= Wallet::where('user_id', $user->id)->first();
        // $data['logs'] = AddressVerification::where(['user_id' => $user->id, 'verification_id'=>$slug->id])->latest()->get();
    return $data;   
    }

  
}


