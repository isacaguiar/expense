import React, { useId, useMemo, useState } from 'react';
import { Link as RouterLink } from 'react-router-dom';
import axios from 'axios';
import {
  Alert,
  Box,
  Button,
  Card,
  CardActionArea,
  CircularProgress,
  Snackbar,
  TextField,
  Tooltip,
  Typography
} from '@mui/material';
import AccountBalanceWalletOutlinedIcon from '@mui/icons-material/AccountBalanceWalletOutlined';
import AddIcon from '@mui/icons-material/Add';
import ChevronRightIcon from '@mui/icons-material/ChevronRight';
import DeleteGroupDialog from '../components/DeleteGroupDialog';
import GroupCard from '../components/GroupCard';
import ReceivedInvitations from '../components/ReceivedInvitations';
import { API_BASE_URL } from '../config';
import { useMyGroups } from '../hooks/useMyGroups';
import { useMyOverview } from '../hooks/useMyOverview';
import DespesasThemeScope from '../theme/DespesasThemeScope';
import { brandColors } from '../theme/brandColors';
import type { GroupListItem } from '../types/group';
import { joinGroupsWithOverview } from '../utils/painelGroups';

/**
 * Painel (`/painel`): a página de entrada. Um cartão por grupo do usuário, com o ciclo, os integrantes e
 * quanto há a pagar e a receber, para escolher o grupo já vendo os números, e o botão que abre as despesas
 * dele. Junta o Painel financeiro e o antigo Meus Grupos.
 *
 * A lista-base é `GET /api/groups` (completa) e os números vêm de `GET /api/me/overview`, juntados por
 * `group.id` em `joinGroupsWithOverview`, que também decide a ordem. A página só exibe: não recalcula nada.
 * A lista é obrigatória (erro dela é erro da página); o overview é enriquecimento (se faltar, os cartões
 * aparecem com "—").
 *
 * docs/feature/concluidas/202612/20261214-painel-unificado-meus-grupos/plan.md §3
 */
const MyPanel: React.FC = () => {
  const {
    groups,
    currentUserId,
    maxGroupsPerUser,
    loading: groupsLoading,
    error: groupsError,
    removeGroup
  } = useMyGroups();
  const { data: overview, loading: overviewLoading, error: overviewError, reload: reloadOverview } = useMyOverview();
  const [search, setSearch] = useState<string>('');
  const [groupToDelete, setGroupToDelete] = useState<GroupListItem | null>(null);
  const [deletedMessage, setDeletedMessage] = useState<string | null>(null);
  const spendingTitleId = useId();
  const spendingHintId = useId();

  // Limite de grupos criados, como no antigo Meus Grupos: conta os grupos que o usuário criou contra o
  // `max_groups_per_user` do `/api/me`. Enquanto o `/api/me` não responde (ou se falhar) o limite é nulo e
  // o botão fica habilitado: o servidor continua barrando o excesso.
  const myGroupsCount = groups.filter(group => group.created_by === currentUserId).length;
  const reachedCreationLimit = maxGroupsPerUser !== null && myGroupsCount >= maxGroupsPerUser;

  const items = useMemo(() => joinGroupsWithOverview(groups, overview), [groups, overview]);
  const filteredItems = items.filter(({ group }) => group.name.toLowerCase().includes(search.toLowerCase()));

  // Os cartões só aparecem quando lista e overview terminaram a primeira carga: mostrá-los antes e deixar
  // os números chegarem depois reordenaria a lista na frente do usuário.
  const loading = groupsLoading || overviewLoading;

  // O `DELETE` é daqui (o diálogo só devolve os dois cliques). Só depois da resposta o cartão sai da lista
  // local: com falha o cartão e o diálogo ficam, para tentar de novo ou cancelar. O servidor decide se a
  // exclusão apaga ou arquiva o grupo (ciclo com fechamento selado) e a mensagem dele é a que se mostra.
  const handleConfirmDelete = () => {
    if (groupToDelete === null) return;

    const { id } = groupToDelete;
    const token = localStorage.getItem('accessToken');
    axios
      .delete<{ message?: string }>(`${API_BASE_URL}/api/groups/${id}`, {
        headers: { Authorization: token ? `Bearer ${token}` : '' }
      })
      .then(res => {
        removeGroup(id);
        setGroupToDelete(null);
        setDeletedMessage(res.data.message ?? 'Grupo excluído com sucesso.');
      })
      .catch(err => {
        console.error('Erro ao excluir grupo:', err);
        alert('Falha ao excluir grupo.');
      });
  };

  const renderGroups = () => {
    if (groups.length === 0) {
      return <Typography color="text.secondary">Você ainda não participa de nenhum grupo.</Typography>;
    }

    if (filteredItems.length === 0) {
      return <Typography color="text.secondary">Nenhum grupo encontrado.</Typography>;
    }

    // Uma coluna no celular, duas a partir de `md`: o cartão leve é curto e uma coluna só desperdiçaria a tela larga.
    return (
      <Box
        display="grid"
        gap={2}
        gridTemplateColumns={{ xs: 'minmax(0, 1fr)', md: 'repeat(2, minmax(0, 1fr))' }}
      >
        {filteredItems.map(item => (
          <GroupCard key={item.group.id} item={item} onDelete={setGroupToDelete} />
        ))}
      </Box>
    );
  };

  const renderContent = () => {
    // O erro da lista não espera o overview: não há o que mostrar sem ela.
    if (groupsError) {
      return <Typography color="error">{groupsError}</Typography>;
    }

    if (loading) {
      return (
        <Box display="flex" justifyContent="center" mt={4}>
          <CircularProgress />
        </Box>
      );
    }

    return (
      <>
        <ReceivedInvitations />

        {/* "Meus gastos" (R4): um acesso, sem número. Um número pediria uma chamada a mais só para o cabeçalho. */}
        <Card variant="outlined" sx={{ mb: 3, borderRadius: 2 }}>
          <CardActionArea
            component={RouterLink}
            to="/meus-gastos"
            aria-labelledby={spendingTitleId}
            aria-describedby={spendingHintId}
          >
            <Box display="flex" alignItems="center" gap={2} p={2}>
              <Box
                display="flex"
                alignItems="center"
                justifyContent="center"
                flexShrink={0}
                width={44}
                height={44}
                borderRadius={2}
                sx={{ bgcolor: brandColors.primaryLight, color: brandColors.primary }}
              >
                <AccountBalanceWalletOutlinedIcon />
              </Box>
              <Box flex={1} minWidth={0}>
                <Typography id={spendingTitleId} variant="subtitle1" fontWeight={700}>
                  Meus gastos
                </Typography>
                <Typography id={spendingHintId} variant="body2" color="text.secondary">
                  Seus gastos pessoais do mês, entre os grupos
                </Typography>
              </Box>
              <ChevronRightIcon color="action" />
            </Box>
          </CardActionArea>
        </Card>

        <Box display="flex" justifyContent="space-between" alignItems="center" gap={2} mb={3} flexWrap="wrap">
          <TextField
            label="Buscar grupo"
            value={search}
            onChange={event => setSearch(event.target.value)}
            size="small"
            sx={{ minWidth: 260 }}
          />
          <Tooltip title={reachedCreationLimit ? `Você já atingiu o limite de ${maxGroupsPerUser} grupos criados.` : ''}>
            <span>
              <Button
                variant="contained"
                startIcon={<AddIcon />}
                component={RouterLink}
                to="/groups/new"
                disabled={reachedCreationLimit}
              >
                Novo grupo
              </Button>
            </span>
          </Tooltip>
        </Box>

        <Typography variant="h5" component="h2" fontWeight={700} gutterBottom>
          Meus grupos
        </Typography>

        {/* Overview falho (R12): os cartões ficam, com "—", e este aviso deixa tentar de novo. Sem grupos não há número a recuperar. */}
        {overviewError && groups.length > 0 && (
          <Alert
            severity="warning"
            sx={{ mb: 2 }}
            action={
              <Button color="inherit" size="small" onClick={reloadOverview}>
                Tentar novamente
              </Button>
            }
          >
            Não foi possível carregar os valores a pagar e a receber dos grupos.
          </Alert>
        )}

        {renderGroups()}
      </>
    );
  };

  return (
    <DespesasThemeScope>
      {renderContent()}

      <DeleteGroupDialog group={groupToDelete} onCancel={() => setGroupToDelete(null)} onConfirm={handleConfirmDelete} />

      <Snackbar
        open={deletedMessage !== null}
        autoHideDuration={4000}
        onClose={() => setDeletedMessage(null)}
        anchorOrigin={{ vertical: 'bottom', horizontal: 'center' }}
      >
        <Alert onClose={() => setDeletedMessage(null)} severity="success" variant="filled">
          {deletedMessage}
        </Alert>
      </Snackbar>
    </DespesasThemeScope>
  );
};

export default MyPanel;
