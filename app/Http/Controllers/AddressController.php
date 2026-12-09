<?php

namespace App\Http\Controllers;
  
use App\Events\AddressVerificationCreated;
use Illuminate\Http\Request;  
use App\Models\AddressVerification;
use App\Models\AddressVerificationDetail;
use App\Models\Verification;
use Illuminate\Support\Facades\Validator;
use App\Models\User;
use App\Models\Client;
use App\Traits\generateHeaderReports;
use Illuminate\Support\Str;
use App\Traits\GenerateRef;
use Illuminate\Support\Facades\DB;
use App\Models\Transaction;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Session;
use App\Models\FieldInput;
use App\Models\Lga;
use App\Models\States;
use App\Traits\sandbox;
use App\Models\Wallet;
use App\Services\Base;
use App\Services\verifyMeAddress;
use App\Support\AddressStatus;
use Illuminate\Support\Facades\File;
use Vinkla\Hashids\Facades\Hashids;

class AddressController extends Controller
{
  use GenerateRef;
  use generateHeaderReports;
  use sandbox;
  public function __construct(
    public readonly verifyMeAddress $verifyMeAddress,
    public readonly Base $base
  )
  {
    // return $this->middleware('clients');
  }
  

  public function AddressIndex($slug)
  {
    $verification = Verification::where('slug', $slug)
      ->where('report_type', 'address')
      ->firstOrFail();

    $data = $this->generateAddressReport($verification->slug);
    // dd($data);
    return view('users.address.index', $data); 
  }

  public function showCreateCandidate($slug)
  {

   
    $data = $this->generateCreateCandidateData($slug);

    return view('users.address.createAddressCandidate', $data);
  }

  public function createCandidate(Request $request, $slug)
  {
    $slug = Verification::where('slug', $slug)->first();
    $valid = Validator::make($request->all(), [
      'first_name' => 'required|string',
      'middle_name' => 'nullable|string',
      'last_name' => 'required|string',
      'phone' => 'required|min:11|max:11',
      'email' => 'nullable|email',
      'dob' => 'nullable|date_format:"Y-m-d"',
      // 'image' => 'required|image|mimes:jpeg,png,jpg|max:2048'
    ]);
    if ($valid->fails()) {
      Session::flash('alert', 'error');
      Session::flash('message', $valid->errors()->first());
      return redirect()->back()->withErrors($valid)->withInput($request->all());
    }
    try {
      return $this->verifyMeAddress->createCandidate($request, $slug);
    } catch (\Exception $e) {
      DB::rollBack();
      Session::flash('alert', 'error');
      Session::flash('message', 'Something went wrong, Pleae try again');
      return back()->with(['errors' => $e->getMessage()])->withInput($request->all());
    }
  }

  public function showVerificationDetailsForm(Request $req, $slug, $service_ref)
  {
    if($slug == ' '){
      $slug = $req->slug;
    }
    //  dd($slug);
    // $token = $this->base->generateToken();
    // dd($token);

    $data = $this->generateAddressReportVerify($slug);
    $data['service_ref'] = $service_ref;
    $data['states'] = States::get();
    $data['address'] = Verification::where('report_type', '=', 'address')->get();
    return view('users.address.verifyAddress', $data);
  }

  public function submitAddressVerify(Request $request, $service_ref)
  {
    try{
    if (!isset($service_ref)) {
      Session::flash('alert', 'error');
      Session::flash('message', 'Bad request, refresh page');
      return redirect()->back()->withInput($request->all());
    }
     return  $this->verifyMeAddress->submitAddressVerify($request,$service_ref);
  
  }catch(\Exception $e){
    Session::flash('alert', 'error');
      Session::flash('message', 'Bad request, refresh page');
      return redirect()->back()->withInput($request->all());
    }
  }

  public function ViewCandidateAddresses($verification_id){


    $id = Hashids::connection('verify')->decode($verification_id)[0] ?? null;
    // Only the client who owns the candidate may view it.
    $candidate = AddressVerification::where('id', $id)->where('user_id', auth()->id())->firstOrFail();

    $verification = AddressVerificationDetail::where('address_verification_id', $candidate->id)->get();
    if ($verification->isEmpty()) {
      abort(404);
    }

    // Status groups computed before `candidate` is overwritten below.
    $states = $verification->mapWithKeys(fn ($v) => [$v->id => $v->status_display['state']]);
    $data['verified'] = $verification->filter(fn ($v) => $states[$v->id] === AddressStatus::VERIFIED);
    // "Pending Address" card: everything still open (pending, in progress, awaiting reschedule).
    $data['not_verified'] = $verification->filter(fn ($v) => in_array($states[$v->id], [AddressStatus::PENDING, AddressStatus::IN_PROGRESS]));

    foreach($verification as $verify)
    {
      $verify->hashid = encodeId($verify->id);
      $verify->candidate =  empty($verify->guarantor)? json_decode($verify->candidate) :json_decode($verify->guarantor) ;
    }

    $data['candidate'] =  $candidate->first_name . $candidate->last_name;
    $data['verification'] = $verification;

    // dd($data['verification']);

    return view('users.address.verifications', $data);
  }

  public function verificationReport($slug, $addressId)
  {

    
    $slug = explode('-', $slug)['0'];
  
    if($slug == 'guarantor')
    {
      $slug = 'reference-address';
    }else{
      $slug = $slug.'-address';
    }


    $slug = Verification::where('slug', $slug)->first();
    
   $addressId = decodeId($addressId);
    // Only the client who owns the request may view its report.
    $address_verification = AddressVerificationDetail::where(['id' => $addressId])
      ->whereHas('addressVerification', fn ($q) => $q->where('user_id', auth()->id()))
      ->firstOrFail();
    $address_verification->candidate = json_decode($address_verification->candidate,true);
    if ($address_verification->business != null) $address_verification->business = json_decode($address_verification->business);
    if ($address_verification->guarantor != null) $address_verification->guarantor = json_decode($address_verification->guarantor, true);
  
// dd(  $address_verification->candidate);
    $address_verification->agent = json_decode($address_verification->agent);
    $address_verification->address = json_decode($address_verification->address);
    $address_verification->notes = json_decode($address_verification->notes);
    $address_verification->images = json_decode($address_verification->images);
    $address_verification->links = json_decode($address_verification->links);

    $address_verification->created_at;



    return view('users.address.addressReport', ['slug' => $slug, 'address_verification' => $address_verification]);
  }

  public function chargeUser($amount, $ext_ref, $type, $acount)
  {
      $user = User::where('id', auth()->user()->id)->first();
      $wallet = Wallet::where('user_id', $user->id)->first();
      $newWallet = $user->wallet->avail_balance - $amount;
      $update = Wallet::where('user_id', $user->id)
          ->update([
              'book_balance' => $wallet->avail_balance,
              'avail_balance' => $newWallet,
          ]);
      $refs = $this->GenerateRef();
      Transaction::create([
          'ref' => $refs,
          'user_id' => $user->id,
          'external_ref' => $ext_ref,
          'purpose' => $type,
          'service_type' => $type,
          'total_amount_payable' => $amount,
          'payment_method' => 'Wallet Payment',
          'type'  => 'DEBIT',
          'amount' => $amount,
          'prev_balance' => $wallet->avail_balance,
          'avail_balance' => $newWallet
      ]);
      return $update;
  }

  public function getLga(Request $req)
  {
    $lga = Lga::where('state_id', $req->states)->pluck('name');
    return response()->json(['data' => $lga]);
  }

  public function storeStates()
  {
      $states = File::get(base_path('app/Services/states.json'));
      $states = json_decode($states, true);
      $getState = States::get();
      if(count($getState) > 5) return $states;
      foreach($states as $state)
      {
         $ss = States::create([
              'name' => $state['state']
          ]);
          if($ss)
          foreach($state['lgas'] as $lgs)
          {
             $ssd = Lga::create([
                  'state_id' => $ss->id,
                  'name' => $lgs
              ]);
          }
      }
      return $states;

  }

  public function testToken()
{
   $token = $this->base->generateToken()['accessToken'];
   dd($token);
}
}
