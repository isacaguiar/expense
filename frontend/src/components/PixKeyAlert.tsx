import React, { useState } from 'react';
import { Alert, Button, IconButton } from '@mui/material';
import CloseIcon from '@mui/icons-material/Close';
import { matchPath, useLocation, useNavigate } from 'react-router-dom';
import type { PixStatus } from '../utils/pixKey';

// A dispensa vale para a sessão do navegador (D3-B): um novo login a traz de volta enquanto a chave estiver inválida.
// É só preferência de tela, não medição: não depende do consentimento de cookies.
const DISMISSED_KEY = 'pixKeyAlertDismissed';

// O navegador pode negar o acesso ao `sessionStorage` (modo privado, política do site): sem ele, o aviso só some até
// a página ser recarregada, em vez de quebrar a tela.
const wasDismissed = (): boolean => {
  try {
    return sessionStorage.getItem(DISMISSED_KEY) !== null;
  } catch {
    return false;
  }
};

const rememberDismissal = (): void => {
  try {
    sessionStorage.setItem(DISMISSED_KEY, '1');
  } catch {
    // sem `sessionStorage`, vale só o estado da tela
  }
};

type PixKeyAlertProps = {
  /** O `pix_status` de `GET /api/me`; sem o campo (ainda carregando, API antiga) não há aviso. */
  status: PixStatus | null | undefined;
};

/**
 * Aviso no topo das telas para quem tem a chave Pix inválida: do jeito que está, o pagamento por QR Code pode falhar.
 * Só aparece com `status` `invalid`, nunca no perfil (lá o próprio campo avisa) e some ao ser fechado, até a próxima
 * sessão do navegador. Feature `docs/feature/concluidas/202612/20261211-chave-pix-tipada-e-crc`, plan §8.
 */
const PixKeyAlert: React.FC<PixKeyAlertProps> = ({ status }) => {
  const location = useLocation();
  const navigate = useNavigate();
  const [dismissed, setDismissed] = useState<boolean>(wasDismissed);

  if (status !== 'invalid' || dismissed || matchPath('/profile', location.pathname)) return null;

  const handleClose = () => {
    rememberDismissal();
    setDismissed(true);
  };

  return (
    <Alert
      severity="warning"
      sx={{ mb: 2 }}
      action={
        <>
          <Button color="inherit" size="small" onClick={() => navigate('/profile')}>
            Atualizar chave
          </Button>
          <IconButton aria-label="Fechar" color="inherit" size="small" onClick={handleClose}>
            <CloseIcon fontSize="small" />
          </IconButton>
        </>
      }
    >
      Sua chave Pix precisa de revisão: do jeito que está, o pagamento por QR Code pode falhar.
    </Alert>
  );
};

export default PixKeyAlert;
