<?php

namespace App\Notifications;

use App\Models\Announcement;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/** Cloche de l'application parent : nouvelle annonce de l'école. */
class NewAnnouncement extends Notification
{
    public function __construct(private Announcement $announcement) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'annonce',
            'title' => 'Annonce : '.$this->announcement->title,
            'text' => Str::limit($this->announcement->body, 90),
            'announcement_id' => $this->announcement->id,
            'url' => route('annonces.show', $this->announcement, absolute: false),
        ];
    }
}
