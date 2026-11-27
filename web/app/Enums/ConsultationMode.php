<?php

namespace App\Enums;

enum ConsultationMode: string
{
    case Video = 'video';
    case Audio = 'audio';
    case InPerson = 'in_person';

    public function label(): string
    {
        return match ($this) {
            self::Video => 'Video consultation',
            self::Audio => 'Audio consultation',
            self::InPerson => 'In-person visit',
        };
    }

    /** Only video consultations use the video room workflow. */
    public function usesVideoRoom(): bool
    {
        return $this === self::Video;
    }
}
