<?php

namespace App\Models;

use App\Enums\ResumeModel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Variação do currículo para um foco (stack, área, tipo de vaga), criada e preenchida pela própria pessoa.
 * Diferente do currículo por vaga, não está ligada a um anúncio.
 */
class ResumeVariant extends Model
{
    protected $fillable = ['name', 'category', 'description', 'job_description', 'html', 'resume_model', 'recommendations'];

    /** Tamanho máximo da descrição de vaga colada (um anúncio longo cabe com folga). */
    public const JOB_DESCRIPTION_MAX = 20000;

    protected function casts(): array
    {
        return ['recommendations' => 'array', 'resume_model' => ResumeModel::class];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * O alvo da variação, no formato que a IA usa para comparar (como se fosse uma vaga).
     * Com a descrição de uma vaga colada, o alvo é essa vaga; sem ela, o foco que a pessoa deu.
     */
    public function asTarget(): JobPosting
    {
        $focus = trim(($this->category ? $this->category.' — ' : '').$this->name);

        if (filled($this->job_description)) {
            return new JobPosting([
                'title' => $focus,
                'description' => trim($this->job_description)
                    .($this->description ? "\n\nO que a pessoa quer destacar: ".$this->description : ''),
            ]);
        }

        return new JobPosting([
            'title' => $focus,
            'description' => 'Currículo de uso geral (não é para uma vaga específica), com foco em: '.$focus.'.'
                .($this->description ? "\nO que a pessoa quer destacar: ".$this->description : ''),
        ]);
    }
}
