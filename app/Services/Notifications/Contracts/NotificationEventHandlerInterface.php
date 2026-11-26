<?php

namespace App\Services\Notifications\Contracts;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

interface NotificationEventHandlerInterface
{
    /**
     * Kunci unik event yang terdaftar di notification_events (misal: 'rkbmd.submitted').
     */
    public function eventKey(): string;

    /**
     * Menentukan kandidat user internal yang berhak menerima notifikasi sesuai ruang lingkup data.
     * Filter opt-in per-user (notifications_enabled & preferences) akan dilakukan oleh dispatcher.
     *
     * @return Collection<int, \App\Models\User>
     */
    public function resolveCandidateUsers(Model $subject, array $context = []): Collection;

    /**
     * Membangun daftar variabel placeholder untuk template pesan event ini.
     *
     * @return array<string, mixed>
     */
    public function buildVariables(Model $subject, array $context = []): array;
}
