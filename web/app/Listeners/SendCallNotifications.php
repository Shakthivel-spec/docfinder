<?php

namespace App\Listeners;

use App\Events\CallEnded;
use App\Events\CallParticipantJoined;
use App\Services\Notifier;

/**
 * Video-call push notifications: the other participant learns that the call ended or that someone has joined.
 * (An open call screen also polls join-status, so this mainly serves a backgrounded app.)
 */
class SendCallNotifications
{
    public function __construct(private readonly Notifier $notifier) {}

    public function ended(CallEnded $event): void
    {
        $a = $event->appointment->loadMissing(['doctor', 'patient']);
        $other = $event->endedBy->id === $a->doctor_id ? $a->patient : $a->doctor;
        $who = $event->endedBy->id === $a->doctor_id ? 'The doctor' : 'The patient';

        $this->notifier->send($other, 'call_ended', 'Call ended', "{$who} ended the video consultation.",
            ['route' => $this->route($a, $other), 'appointment_id' => $a->id], "call_ended:{$a->id}", 1);
    }

    public function joined(CallParticipantJoined $event): void
    {
        $a = $event->appointment->loadMissing(['doctor', 'patient']);
        $joinedIsDoctor = $event->user->id === $a->doctor_id;
        $other = $joinedIsDoctor ? $a->patient : $a->doctor;

        $this->notifier->send($other, $joinedIsDoctor ? 'doctor_joined' : 'patient_joined',
            $joinedIsDoctor ? 'Your doctor has joined' : 'Your patient has joined',
            $joinedIsDoctor ? 'You can join the video consultation now.' : 'The patient is waiting in the video room.',
            // Tapping it goes straight into the room (the other person is already there).
            ['route' => '/room/'.$a->id, 'appointment_id' => $a->id, 'action' => 'join'], "joined:{$a->id}:{$event->user->id}", 5);
    }

    private function route($appointment, $recipient): string
    {
        return $this->notifier->appointmentRoute($appointment, $recipient);
    }
}
