<?php

namespace App\Repositories;

use App\Models\Drawing;
use Illuminate\Database\Eloquent\Collection;

class DrawingsRepository
{
    public function fetchDrawings(int $campaignId, bool $includeGmLayer): Collection
    {
        return Drawing::query()
            ->where('campaign_id', $campaignId)
            ->when(! $includeGmLayer, fn ($query) => $query->where('layer', '!=', 'gm'))
            ->get();
    }

    public function findDrawing(int $drawingId, int $campaignId): ?Drawing
    {
        return Drawing::query()->where('id', $drawingId)->where('campaign_id', $campaignId)->first();
    }

    public function storeDrawing(array $data, int $campaignId): Drawing
    {
        return Drawing::query()->create([
            'type'        => $data['type'],
            'layer'       => $data['layer'] ?? 'map',
            'data'        => $data['data'] ?? [],
            'campaign_id' => $campaignId,
        ]);
    }

    public function updateDrawing(int $drawingId, int $campaignId, array $data): bool
    {
        return (bool) Drawing::query()->where('id', $drawingId)->where('campaign_id', $campaignId)->update(['data' => $data]);
    }

    public function updateDrawingLayer(int $drawingId, int $campaignId, string $layer): bool
    {
        return (bool) Drawing::query()->where('id', $drawingId)->where('campaign_id', $campaignId)->update(['layer' => $layer]);
    }

    public function deleteDrawing(int $drawingId, int $campaignId): bool
    {
        return (bool) Drawing::query()->where('id', $drawingId)->where('campaign_id', $campaignId)->delete();
    }
}
