import React from 'react';
import { Navigate, useParams } from 'react-router-dom';

/**
 * `/groups/:id/summary` já foi a Home do grupo; hoje a Despesas reúne os totais e a lista
 * (feature 20261218-home-e-despesas-numa-pagina). A rota só sobrevive como redirecionamento,
 * porque link salvo, e-mail e favorito ainda apontam para ela. `replace` para o "voltar" não
 * cair de novo aqui.
 */
const SummaryRedirect: React.FC = () => {
  const { id } = useParams<{ id: string }>();
  return <Navigate to={`/groups/${id}/expenses`} replace />;
};

export default SummaryRedirect;
