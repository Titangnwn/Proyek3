<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Report extends Model
{
    use HasFactory, SoftDeletes;

    public const STATUS_PENDING = 'PENDING';
    public const STATUS_CONFIRMED = 'CONFIRMED';
    public const STATUS_REJECTED = 'REJECTED';
    public const STATUS_RESOLVED = 'RESOLVED';

    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_CONFIRMED,
        self::STATUS_REJECTED,
        self::STATUS_RESOLVED,
    ];

    public const CATEGORIES = [
        'Banjir',
        'Kebakaran',
        'Tanah Longsor',
        'Pohon Tumbang',
        'Kemacetan',
        'Kejadian Lainnya',
    ];

    public const AREAS = [
        'Bandung Timur',
        'Bandung Utara',
        'Bandung Barat',
        'Bandung Selatan',
    ];

    protected $fillable = [
        'user_id',
        'category',
        'title',
        'description',
        'address',
        'latitude',
        'longitude',
        'area',
        'status',
        'is_demo',
        'approved_at',
        'resolved_at',
        'last_activity_at',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'is_demo' => 'boolean',
            'approved_at' => 'datetime',
            'resolved_at' => 'datetime',
            'last_activity_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function images(): HasMany
    {
        return $this->hasMany(ReportImage::class);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class)->orderBy('created_at');
    }
}
