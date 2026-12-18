import React, { useState } from 'react';
import { Alert, Button, Dialog, DialogActions, DialogContent, DialogTitle, Typography } from '@mui/material';
import type { GroupListItem } from '../types/group';

type DeleteGroupDialogProps = {
  /** O grupo a excluir. `null` fecha o diálogo. */
  group: GroupListItem | null;
  onCancel: () => void;
  onConfirm: () => void;
};

/**
 * Confirmação de "Excluir grupo", extraída do antigo `Dashboard` (removido) sem mudar o texto. O aviso depende do grupo
 * ter ou não fechamento selado (`cycle_snapshots_exists`): com ele o grupo é arquivado e o histórico
 * fica; sem ele a exclusão é física e irreversível. O `DELETE`, a mensagem de sucesso e a falha ficam
 * com a página, que só recebe os dois cliques.
 *
 * O texto continua dizendo "Meus Grupos": é o título da seção da página (specify D1 = B).
 *
 * docs/feature/concluidas/202612/20261214-painel-unificado-meus-grupos/plan.md §2
 */
const DeleteGroupDialog: React.FC<DeleteGroupDialogProps> = ({ group, onCancel, onConfirm }) => {
  // Quando `group` vira `null` o MUI ainda leva um instante para tirar o diálogo da tela. Guardar o
  // último grupo evita o texto trocar para uma frase genérica e o aviso sumir durante essa saída.
  const [lastGroup, setLastGroup] = useState<GroupListItem | null>(group);
  if (group !== null && group !== lastGroup) setLastGroup(group);
  const shown = group ?? lastGroup;

  return (
    <Dialog open={group !== null} onClose={onCancel} slotProps={{ paper: { sx: { borderRadius: 2 } } }}>
      <DialogTitle>Excluir grupo</DialogTitle>
      <DialogContent dividers>
        {shown && (
          <>
            <Typography gutterBottom>{`Tem certeza que deseja excluir o grupo "${shown.name}"?`}</Typography>
            <Alert severity={shown.cycle_snapshots_exists ? 'info' : 'warning'}>
              {shown.cycle_snapshots_exists
                ? 'O histórico deste grupo (despesas, participantes e fechamentos) será preservado. Ele deixa de aparecer em "Meus Grupos" e não aceita mais novas despesas, participantes ou fechamentos.'
                : 'Esta ação é irreversível: o grupo e todas as despesas, participações e fechamentos associados serão apagados permanentemente.'}
            </Alert>
          </>
        )}
      </DialogContent>
      <DialogActions>
        <Button onClick={onCancel}>Cancelar</Button>
        <Button variant="contained" color="error" onClick={onConfirm}>
          Excluir
        </Button>
      </DialogActions>
    </Dialog>
  );
};

export default DeleteGroupDialog;
