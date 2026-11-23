<?php

namespace App\Modules\Shared\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class AiChatMessage extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'role_scope', 'sender', 'content', 'latency_ms'];

    protected $dateFormat = 'Y-m-d H:i:s.u';
}
