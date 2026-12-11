<?php

namespace App\Models;

use App\Enums\ResumeModel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ResumeTailoring extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['recommendations' => 'array', 'resume_model' => ResumeModel::class];
    }

    public function jobPosting(): BelongsTo
    {
        return $this->belongsTo(JobPosting::class);
    }
}
