<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ZohoCustomerSync extends Model
{
    protected $guarded = [];
    protected $casts = ['last_synced_at' => 'datetime'];
    public function integration() { return $this->belongsTo(PortalAccount::class, 'portal_account_id'); }
    public function organization() { return $this->belongsTo(Organization::class); }
    public function user() { return $this->belongsTo(User::class); }
    public function invitation() { return $this->belongsTo(NotificationLog::class, 'invitation_log_id'); }
}
