<?php

namespace App\Exceptions;

use DomainException;

/**
 * O adiantamento de parcela não pode ser enviado, decidido ou retirado nesse estado: parcela inexistente
 * ou não paga, ciclo fechado ou com acerto já confirmado, adiantamento já decidido (feature
 * 20261129-adiantamento-de-parcela, plan §2). A mensagem vai ao usuário e o controller a devolve como
 * `422 { error }`, o formato das rotas de acerto.
 */
class PrepaymentRefused extends DomainException {}
