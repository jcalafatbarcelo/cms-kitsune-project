<?php

namespace Modules\Media\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Media\Enums\MediaSourceKey;

class MediaSource extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['priority' => 'integer'];
    }

    public function media(): BelongsTo
    {
        return $this->belongsTo(Media::class);
    }

    public function files(): HasMany
    {
        return $this->hasMany(MediaFile::class, 'source_id');
    }

    public function sourceKey(): ?MediaSourceKey
    {
        return MediaSourceKey::tryFrom($this->key);
    }

    public function mediaQuery(): ?string
    {
        return $this->sourceKey()?->mediaQuery();
    }

    public function isDefault(): bool
    {
        return $this->key === MediaSourceKey::Default->value;
    }
}
