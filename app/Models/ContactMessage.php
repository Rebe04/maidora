<?php

namespace App\Models;

use App\Enums\MessageStatus;
use App\Models\Concerns\HasNotes;
use Database\Factories\ContactMessageFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** A message sent from the Contact page, read and answered from the admin's inbox. */
class ContactMessage extends Model
{
    /** @use HasFactory<ContactMessageFactory> */
    use HasFactory, HasNotes;

    protected $fillable = ['name', 'email', 'phone', 'topic', 'message', 'status', 'source_url'];

    protected $attributes = [
        'status' => 'new',
    ];

    protected function casts(): array
    {
        return [
            'status' => MessageStatus::class,
        ];
    }
}
