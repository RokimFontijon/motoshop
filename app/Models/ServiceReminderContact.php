<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A record that the shop called or texted a customer about a service that is due. */
class ServiceReminderContact extends Model
{
    public const METHODS = ['call' => 'Call', 'sms' => 'SMS', 'messenger' => 'Messenger', 'visit' => 'Walk-in / visit'];

    public $timestamps = false;

    protected $fillable = ['motorcycle_id', 'service_type_id', 'user_id', 'method', 'note', 'contacted_at'];

    protected function casts(): array
    {
        return ['contacted_at' => 'datetime'];
    }

    public function motorcycle(): BelongsTo
    {
        return $this->belongsTo(Motorcycle::class);
    }

    public function serviceType(): BelongsTo
    {
        return $this->belongsTo(ServiceType::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
