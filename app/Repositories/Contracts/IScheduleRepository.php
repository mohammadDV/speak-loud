<?php

namespace App\Repositories\Contracts;

use App\Models\Schedule;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Support\Collection;

interface IScheduleRepository
{
    public function findById(int $id): ?Schedule;

    public function findByUser(int $userId): Collection;

    public function countByUser(int $userId): int;

    public function create(array $data): Schedule;

    public function update(int $id, array $data): Schedule;

    public function delete(int $id): bool;

    public function countAcceptedClaims(int $scheduleId): int;

    public function searchOpenSchedules(array $filters, ?int $viewerId): Paginator;

    /**
     * @param  list<int>  $ids
     * @return Collection<int, Schedule>
     */
    public function findOpenSchedulesByIds(array $ids, ?int $viewerId): Collection;

    public function openSchedulesForHost(int $hostId, ?int $viewerId): Collection;
}
