import React, { useState } from 'react';
import { Box, Divider, IconButton, Menu, MenuItem, Typography } from '@mui/material';
import type {
  ClassificationChoice,
  SpendingCategoryKey,
  SpendingCategoryOption,
  SpendingItem
} from '../types/spending';
import { formatShortDate } from '../utils/dates';
import { formatMoney } from '../utils/money';
import CategoryIcon from './CategoryIcon';

type SpendingRowProps = {
  item: SpendingItem;
  /** As categorias que a API oferece, na ordem em que o menu as lista. */
  categories: SpendingCategoryOption[];
  /** `true` enquanto a categoria desse item está sendo gravada. */
  classifying: boolean;
  onEdit: (item: SpendingItem) => void;
  onClassify: (item: SpendingItem, category: ClassificationChoice) => void;
  /** Mostra a data curta antes da origem; a visão "Por categoria" não agrupa por dia e precisa dela. */
  showDate?: boolean;
};

/**
 * Uma linha compacta de "Meus gastos": ícone da categoria, descrição, origem (Pessoal ou o nome do grupo),
 * categoria e parcela, e o valor. Sem card e sem seletor por linha.
 *
 * - Cota de grupo: o ícone abre o menu de categoria (só a categoria privada do usuário muda; valor e rateio
 *   são do grupo). "Categoria não informada" grava `'none'` (em branco de propósito, vence a sugerida);
 *   "Voltar à sugerida" grava `null` e só aparece quando a despesa tem sugerida.
 * - Lançamento privado: o ícone abre a edição, que já existe.
 * - O nome da categoria sempre aparece escrito na linha; o ícone e a cor são só reforço.
 *
 * docs/feature/20261211-meus-gastos-extrato-e-por-categoria/plan.md §3 e
 * docs/feature/20261211-categoria-sugerida-da-despesa/plan.md §6
 */
/**
 * O tipo da despesa na linha: "À Vista", "Fixa" ou "Parcelada n/N". O rótulo vem pronto do servidor
 * (`expense_type_label`); sem ele (tipo desconhecido, histórico antigo) a linha não mostra nada. Se houver a
 * parcela da ocorrência, ela acompanha o rótulo, mesmo que o tipo não seja reconhecido.
 * feature 20261213-meus-gastos-tipo-de-despesa, plan §5
 */
function typeText(item: SpendingItem): string | null {
  if (item.installment) return `${item.expense_type_label ?? 'Parcelada'} ${item.installment.number}/${item.installment.total}`;
  return item.expense_type_label;
}

const SpendingRow: React.FC<SpendingRowProps> = ({ item, categories, classifying, onEdit, onClassify, showDate = false }) => {
  const [anchor, setAnchor] = useState<HTMLElement | null>(null);
  const classifiable = item.kind === 'shared' && item.expense_id !== null;
  const editable = item.kind === 'personal';
  const uncategorized = item.category === null;

  const icon = <CategoryIcon category={item.category} label={item.category_label} decorative={classifiable || editable} />;

  const choose = (category: ClassificationChoice) => {
    setAnchor(null);
    onClassify(item, category);
  };

  const details = [
    showDate ? formatShortDate(item.date) : null,
    item.origin.name,
    typeText(item)
  ].filter((part): part is string => part !== null);

  return (
    <Box
      component="li"
      sx={{ display: 'flex', alignItems: 'center', gap: 1.5, py: 1, minHeight: 52, borderTop: 1, borderColor: 'divider' }}
    >
      {classifiable ? (
        <>
          <IconButton
            size="small"
            disabled={classifying}
            aria-label={`${uncategorized ? 'Definir' : 'Alterar'} categoria de ${item.description}`}
            aria-haspopup="menu"
            aria-expanded={anchor !== null}
            onClick={event => setAnchor(event.currentTarget)}
          >
            {icon}
          </IconButton>
          <Menu anchorEl={anchor} open={anchor !== null} onClose={() => setAnchor(null)}>
            <MenuItem selected={uncategorized} onClick={() => choose('none')}>
              Categoria não informada
            </MenuItem>
            {categories.map(option => (
              <MenuItem key={option.key} selected={item.category === option.key} onClick={() => choose(option.key)}>
                {option.label}
              </MenuItem>
            ))}
            {item.suggested_category !== null && <Divider />}
            {item.suggested_category !== null && (
              <MenuItem onClick={() => choose(null)}>Voltar à sugerida: {item.suggested_category_label}</MenuItem>
            )}
          </Menu>
        </>
      ) : editable ? (
        <IconButton size="small" aria-label={`Editar ${item.description}`} onClick={() => onEdit(item)}>
          {icon}
        </IconButton>
      ) : (
        icon
      )}

      <Box flexGrow={1} minWidth={0}>
        <Typography variant="body1" noWrap>
          {item.description}
        </Typography>
        <Typography variant="caption" color="text.secondary" display="block" noWrap>
          {details.join(' · ')}
          {' · '}
          <Box component="span" sx={uncategorized ? { color: 'warning.dark' } : undefined}>
            {item.category_label}
          </Box>
        </Typography>
      </Box>

      <Typography variant="body1" fontWeight={500} sx={{ whiteSpace: 'nowrap' }}>
        {formatMoney(item.amount)}
      </Typography>
    </Box>
  );
};

export default SpendingRow;
