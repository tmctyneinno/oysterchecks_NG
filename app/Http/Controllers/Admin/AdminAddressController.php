<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

use App\Models\Verification;
use App\Models\AddressVerification;
use App\Models\AddressVerificationDetail;
use App\Support\AddressStatus;
use Illuminate\Support\Facades\DB;

class AdminAddressController extends Controller
{ 
    // 
    public function AddressIndex($slug){
        $slug = Verification::where(['slug' => $slug])->first();
        $data['slug'] = Verification::where(['slug' => $slug->slug])->first();
    
        // Statuses are stored in mixed case; group them the same way the client pages do.
        $byStatus = fn (array $statuses) => AddressVerification::where('verification_id', $slug->id)
            ->whereIn(DB::raw('UPPER(status)'), $statuses)->get();
        $data['success'] = $byStatus(array_merge(AddressStatus::RAW_COMPLETED, AddressStatus::RAW_LEGACY_NOT_VERIFIED));
        $data['failed'] = $byStatus(AddressStatus::RAW_CANCELLED);
        $data['pending'] = $byStatus(array_merge(AddressStatus::RAW_PENDING, AddressStatus::RAW_IN_PROGRESS));
        $data['logs'] = AddressVerification::with(['addressVerificationDetail', 'verification'])
            ->where(['verification_id'=>$slug->id])->latest()->get();
        return view('admin.address.index', $data); 
    } 

    public function AddressDetails($id){ 
        $address = AddressVerification::where('id', decrypt($id))->first();
        $data['addressVerifications'] = AddressVerification::all();
        $data['addressVerification'] = AddressVerification::where('id', $address->id)->first();
        $data['addressVerificationDetail'] = AddressVerificationDetail::where('address_verification_id', $address->id)->first();
        
        $data['agent'] = $data['addressVerificationDetail'] && $data['addressVerificationDetail']->agent 
        ? json_decode($data['addressVerificationDetail']->agent, true) 
        : null;

        $data['images'] = $data['addressVerificationDetail'] && $data['addressVerificationDetail']->images 
        ? json_decode($data['addressVerificationDetail']->images, true) 
        : [];
        return view('admin.address.details', $data); 
    }
}
