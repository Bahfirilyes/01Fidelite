<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Leçon que le robot a tirée de ses conversations (relecture de la nuit), ajoutée à ses consignes. */
class WhatsAppLesson extends Model
{
    protected $table = 'whatsapp_lessons';

    protected $fillable = ['text', 'conversations', 'active'];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }
}
