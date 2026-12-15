import React, { useId, useState } from 'react';
import { Link as RouterLink } from 'react-router-dom';
import {
  Avatar,
  AvatarGroup,
  Box,
  Button,
  Card,
  Chip,
  IconButton,
  ListItemIcon,
  ListItemText,
  Menu,
  MenuItem,
  Stack,
  Typography
} from '@mui/material';
import DeleteOutlineIcon from '@mui/icons-material/DeleteOutline';
import EditOutlinedIcon from '@mui/icons-material/EditOutlined';
import MoreVertIcon from '@mui/icons-material/MoreVert';
import PeopleOutlineOutlinedIcon from '@mui/icons-material/PeopleOutlineOutlined';
import { cycleStatusChip } from '../hooks/useGroupCycle';
import { getInitials } from '../layouts/group/getInitials';
import { brandColors } from '../theme/brandColors';
import type { GroupListItem } from '../types/group';
import type { OverviewCycle } from '../types/overview';
import { formatDayMonth } from '../utils/dates';
import { formatMoney } from '../utils/money';
import type { PainelGroup } from '../utils/painelGroups';

type GroupCardProps = {
  item: PainelGroup;
  /** Pede a exclusão do grupo; quem confirma e chama a API é a página (`DeleteGroupDialog`). */
  onDelete: (group: GroupListItem) => void;
};

/** O chip do ciclo: "Fecha em dd/mm" na carência (aberto, mas já passou da fronteira), senão o status. */
const cycleChip = (cycle: OverviewCycle) =>
  cycle.status === 'open' && cycle.in_grace
    ? { label: `Fecha em ${formatDayMonth(cycle.closes_at)}`, color: 'warning' as const, variant: undefined }
    : cycleStatusChip[cycle.status];

type Amount = { testId: 'total-owe' | 'total-receive'; label: string; open: number | null; color: string };

/**
 * Cartão leve de um grupo no Painel: o suficiente para escolher o grupo — nome, ciclo, integrantes,
 * quanto há a pagar e a receber — e abrir as despesas. Não paga nem comprova nada: "Pagar" só leva a
 * Pagamentos, e as contas por pessoa ficam lá. Editar, Participantes e Excluir vão no menu ⋮, visíveis
 * a todos como no antigo Meus Grupos (quem decide é o servidor).
 *
 * Os números vêm do overview (`/api/me/overview`); sem ele (grupo acima dos 50 ou overview que falhou)
 * o cartão mostra "—", sem chip, sem "Em dia" e sem "Pagar". O cartão só exibe: não recalcula nada.
 *
 * docs/feature/concluidas/202612/20261214-painel-unificado-meus-grupos/plan.md §2
 */
const GroupCard: React.FC<GroupCardProps> = ({ item, onDelete }) => {
  const { group, overview } = item;
  const titleId = useId();
  const [menuAnchor, setMenuAnchor] = useState<HTMLElement | null>(null);
  const menuOpen = menuAnchor !== null;
  const closeMenu = () => setMenuAnchor(null);

  const chip = overview ? cycleChip(overview.cycle) : null;
  const canPay = overview !== null && overview.owe.open > 0;

  const amounts: Amount[] = [
    {
      testId: 'total-owe',
      label: 'A pagar',
      open: overview?.owe.open ?? null,
      color: overview && overview.owe.open > 0 ? 'error.main' : 'text.primary'
    },
    {
      testId: 'total-receive',
      label: 'A receber',
      open: overview?.receive.open ?? null,
      color: overview && overview.receive.open > 0 ? 'success.main' : 'text.primary'
    }
  ];

  return (
    <Card variant="outlined" sx={{ p: 2, display: 'flex', flexDirection: 'column', gap: 2, minWidth: 0 }}>
      <Box display="flex" justifyContent="space-between" alignItems="flex-start" gap={1} flexWrap="wrap">
        <Box minWidth={0} flex="1 1 12rem">
          <Typography id={titleId} variant="h6" component="h3" fontWeight={700} sx={{ overflowWrap: 'anywhere' }}>
            {group.name}
          </Typography>
          {overview && (
            <Typography variant="caption" color="text.secondary">
              {formatDayMonth(overview.cycle.start)} – {formatDayMonth(overview.cycle.end)}
            </Typography>
          )}
        </Box>
        <Stack direction="row" spacing={1} alignItems="center">
          {overview && !overview.has_open && <Chip label="Em dia" color="success" size="small" />}
          {chip && <Chip label={chip.label} color={chip.color} variant={chip.variant} size="small" />}
          <IconButton
            size="small"
            edge="end"
            aria-label={`Ações do grupo ${group.name}`}
            aria-haspopup="menu"
            aria-expanded={menuOpen}
            aria-controls={menuOpen ? `${titleId}-menu` : undefined}
            onClick={event => setMenuAnchor(event.currentTarget)}
          >
            <MoreVertIcon fontSize="small" />
          </IconButton>
        </Stack>
      </Box>

      <AvatarGroup max={5} sx={{ justifyContent: 'flex-start' }}>
        {group.members.map(member => (
          <Avatar
            key={member.id}
            title={member.name}
            sx={{ bgcolor: brandColors.primaryLight, color: brandColors.primary, fontSize: '0.8rem', width: 32, height: 32 }}
          >
            {getInitials(member.email)}
          </Avatar>
        ))}
      </AvatarGroup>

      <Box display="grid" gap={1.5} gridTemplateColumns="repeat(2, minmax(0, 1fr))">
        {amounts.map(amount => (
          <Box key={amount.testId} data-testid={amount.testId} minWidth={0}>
            <Typography variant="caption" color="text.secondary" component="p">
              {amount.label}
            </Typography>
            <Typography variant="subtitle1" fontWeight={700} color={amount.color}>
              {amount.open === null ? '—' : formatMoney(amount.open)}
            </Typography>
          </Box>
        ))}
      </Box>

      <Box display="flex" gap={1} flexWrap="wrap">
        <Button
          variant="contained"
          component={RouterLink}
          to={`/groups/${group.id}/expenses`}
          aria-describedby={titleId}
        >
          Abrir despesas
        </Button>
        {canPay && (
          <Button
            variant="outlined"
            component={RouterLink}
            to={`/groups/${group.id}/payments`}
            aria-describedby={titleId}
          >
            Pagar
          </Button>
        )}
      </Box>

      {/* O `id` vai na lista (`role="menu"`), não na raiz do popover: é ela que o `aria-controls` do botão aponta. */}
      <Menu anchorEl={menuAnchor} open={menuOpen} onClose={closeMenu} slotProps={{ list: { id: `${titleId}-menu` } }}>
        <MenuItem component={RouterLink} to={`/groups/${group.id}/edit`} onClick={closeMenu}>
          <ListItemIcon>
            <EditOutlinedIcon fontSize="small" />
          </ListItemIcon>
          <ListItemText>Editar</ListItemText>
        </MenuItem>
        <MenuItem component={RouterLink} to={`/groups/${group.id}/members`} onClick={closeMenu}>
          <ListItemIcon>
            <PeopleOutlineOutlinedIcon fontSize="small" />
          </ListItemIcon>
          <ListItemText>Participantes</ListItemText>
        </MenuItem>
        <MenuItem
          onClick={() => {
            closeMenu();
            onDelete(group);
          }}
          sx={{ color: 'error.main' }}
        >
          <ListItemIcon sx={{ color: 'inherit' }}>
            <DeleteOutlineIcon fontSize="small" />
          </ListItemIcon>
          <ListItemText>Excluir</ListItemText>
        </MenuItem>
      </Menu>
    </Card>
  );
};

export default GroupCard;
