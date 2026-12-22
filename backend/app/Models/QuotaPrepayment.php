<?php

namespace App\Models;

use Database\Factories\QuotaPrepaymentFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\URL;

/**
 * Adiantamento de parcela (feature 20261129-adiantamento-de-parcela): a parte de um devedor numa parcela
 * que o credor já marcou como paga, paga antes de o ciclo fechar. Uma linha por (parcela, participante).
 *
 * O estado é derivado (sem coluna `status`): veja `status()`. O estado `expired` (pendente cujo ciclo já
 * fechou) depende do ciclo e por isso é decidido pelo service, não aqui.
 */
class QuotaPrepayment extends Model
{
    use HasFactory;

    /** Enviado e ainda sem decisão do credor: não entra no cálculo do acerto. */
    public const STATUS_PENDING = 'pending';

    /** Aceito pelo credor: desconta a parte do acerto. */
    public const STATUS_ACCEPTED = 'accepted';

    /** Recusado pelo credor: pode ser reenviado ou retirado. */
    public const STATUS_REFUSED = 'refused';

    /** Retirado por quem enviou ou pelo devedor: a linha fica, sem efeito. */
    public const STATUS_WITHDRAWN = 'withdrawn';

    protected $table = 'ex_quota_prepayments';

    protected $fillable = [
        'group_id',
        'quota_id',
        'expense_id',
        'batch_id',
        'user_id',
        'creditor_id',
        'sent_by',
        'cycle_start',
        'amount',
        'proof_path',
        'note',
        'sent_at',
        'accepted_at',
        'refused_at',
        'withdrawn_at',
        'refusal_reason',
    ];

    protected $casts = [
        'cycle_start' => 'date',
        'amount' => 'float',
        'sent_at' => 'datetime',
        'accepted_at' => 'datetime',
        'refused_at' => 'datetime',
        'withdrawn_at' => 'datetime',
    ];

    protected static function newFactory(): QuotaPrepaymentFactory
    {
        return QuotaPrepaymentFactory::new();
    }

    /**
     * Estado derivado, por precedência: `withdrawn_at` é retirado; senão `refused_at`, recusado; senão
     * `accepted_at`, aceito; senão pendente.
     */
    public function status(): string
    {
        if ($this->withdrawn_at !== null) {
            return self::STATUS_WITHDRAWN;
        }

        if ($this->refused_at !== null) {
            return self::STATUS_REFUSED;
        }

        if ($this->accepted_at !== null) {
            return self::STATUS_ACCEPTED;
        }

        return self::STATUS_PENDING;
    }

    /**
     * Os adiantamentos aceitos: os únicos que entram no cálculo do acerto. Retirado e recusado vêm antes
     * do aceito em `status()`, então a consulta os exclui também.
     *
     * @param  Builder<QuotaPrepayment>  $query
     * @return Builder<QuotaPrepayment>
     */
    public function scopeAccepted(Builder $query): Builder
    {
        return $query->whereNotNull('accepted_at')
            ->whereNull('refused_at')
            ->whereNull('withdrawn_at');
    }

    /**
     * Os candidatos a travar a parcela: aceito ou pendente (recusado e retirado ficam de fora). O pendente
     * só trava enquanto o ciclo ainda decide, o que depende do ciclo e é conferido pelo
     * `QuotaPrepaymentService::blocksQuotas`.
     *
     * @param  Builder<QuotaPrepayment>  $query
     * @return Builder<QuotaPrepayment>
     */
    public function scopeBlocking(Builder $query): Builder
    {
        return $query->whereNull('refused_at')->whereNull('withdrawn_at');
    }

    /**
     * URL assinada de curta duração do comprovante, pela rota `proofs.show` (fora do `jwt.auth`; ADR-005).
     * **Sem `$appends`, de propósito:** a URL só sai por montagem explícita, para quem é parte do
     * adiantamento (o credor, o devedor e quem enviou), nunca na serialização do model. Nula sem arquivo ou
     * com o adiantamento retirado (o arquivo sai de cena na retirada).
     */
    public function proofUrl(): ?string
    {
        if (! $this->proof_path || $this->withdrawn_at !== null) {
            return null;
        }

        return URL::temporarySignedRoute('proofs.show', now()->addMinutes(30), [
            'groupId' => $this->group_id,
            'type' => 'prepayment',
            'id' => $this->id,
        ]);
    }

    /** A parcela adiantada (âncora das travas). */
    public function quota(): BelongsTo
    {
        return $this->belongsTo(Quota::class, 'quota_id');
    }

    /** O devedor, de quem é a parte. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** O credor, que decide. */
    public function creditor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creditor_id');
    }

    /** Quem enviou: o devedor ou quem paga por ele. */
    public function sentByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }
}
