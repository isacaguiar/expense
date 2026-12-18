<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Nome nos fechamentos selados da conta excluída (D3-B)
    |--------------------------------------------------------------------------
    |
    | Quando verdadeiro, a exclusão de conta troca o nome dela, nos JSON de `ex_group_cycle_snapshots`, pelo
    | rótulo "Conta excluída #<id>" (`App\Support\SnapshotNameScrubber`). Falso é a D3-A: o nome fica nos
    | fechamentos já selados. A sonda `ClosingBreakdownScrubbedSnapshotTest` (feature 20261116-exclusao-de-conta,
    | TASK-875) provou que o Relatório de Fechamento continua correto com o nome trocado, em snapshot novo e antigo;
    | por isso é `true`. Só mude com decisão registrada na política de privacidade (R15).
    |
    */

    'scrub_snapshots' => true,

];
