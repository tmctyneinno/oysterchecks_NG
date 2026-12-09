<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Support\AddressStatus;

class AddressVerification extends Model
{
    use HasFactory; 

    protected $fillable = [
        'verification_id',
        'slug',
        'service_reference',
        'ref',
        'status',
        'user_id',
        'first_name',
        'middle_name',
        'last_name',
        'phone',
        'email',
        'dob',
        'image',
        'expected_report_date',
        'candidate_id',
        'is_sandbox'
    ]; 

    public function user(){
        return $this->belongsTo(User::class);
    }

    public function verification(){
        return $this->belongsTo(Verification::class, 'verification_id', 'id');
    } 

    public function addressVerificationDetail()
    {
        return $this->hasMany(AddressVerificationDetail::class, 'address_verification_id', 'id');
    }

    /**
     * Display info for the candidate as a whole, based on the most recent request.
     * A candidate with no request yet is shown as pending.
     */
    public function getStatusDisplayAttribute(): array
    {
        $latest = $this->addressVerificationDetail->sortByDesc('id')->first();
        return $latest
            ? AddressStatus::present($latest->status, $latest->task_status)
            : AddressStatus::present($this->status);
    }
}
