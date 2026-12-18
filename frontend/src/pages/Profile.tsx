import React, { useEffect, useRef, useState } from 'react';
import axios from 'axios';
import { useNavigate, useSearchParams } from 'react-router-dom';
import {
  Alert,
  Avatar,
  Box,
  Button,
  Card,
  CardContent,
  Checkbox,
  CircularProgress,
  Divider,
  FormControlLabel,
  MenuItem,
  Snackbar,
  TextField,
  Typography
} from '@mui/material';
import { API_BASE_URL } from '../config';
import { getInitials } from '../layouts/group/getInitials';
import { openConsentBanner } from '../analytics/consent';
import AccountActionDialog, { type AccountActionMode } from '../components/AccountActionDialog';
import { apiErrorMessage } from '../utils/expenseRequest';
import { useShellOutletContext } from '../layouts/shellOutletContext';
import {
  PIX_KEY_TYPE_OPTIONS,
  convertPixKeyText,
  displayStoredPixKey,
  inferPixKeyType,
  isCompletePixKey,
  maskPixKey,
  toStoredPixKey,
  type PixKeyType,
  type PixStatus
} from '../utils/pixKey';

// Texto do campo da chave Pix por tipo: dica de preenchimento, teclado do celular e o aviso de campo incompleto
// (o comprimento é conferido aqui; os dígitos verificadores, só no servidor).
const PIX_KEY_PLACEHOLDER: Record<PixKeyType, string> = {
  cpf: '000.000.000-00',
  cnpj: '00.000.000/0000-00',
  phone: '(71) 99999-9999',
  email: 'nome@exemplo.com',
  random: '00000000-0000-0000-0000-000000000000'
};

const PIX_KEY_INPUT_MODE: Record<PixKeyType, 'numeric' | 'tel' | 'email' | 'text'> = {
  cpf: 'numeric',
  cnpj: 'numeric',
  phone: 'tel',
  email: 'email',
  random: 'text'
};

const PIX_KEY_INCOMPLETE_MESSAGE: Record<PixKeyType, string> = {
  cpf: 'O CPF precisa ter 11 dígitos.',
  cnpj: 'O CNPJ precisa ter 14 dígitos.',
  phone: 'O celular precisa ter DDD e 9 dígitos.',
  email: 'Informe um e-mail com @, como nome@exemplo.com.',
  random: 'A chave aleatória tem 36 caracteres.'
};

const formatWhatsapp = (value: string): string => {
  const digits = value.replace(/\D/g, '').slice(0, 11);
  const ddd = digits.slice(0, 2);
  const firstPart = digits.slice(2, 7);
  const lastPart = digits.slice(7, 11);

  if (digits.length === 0) return '';
  if (digits.length <= 2) return `(${ddd}`;
  if (digits.length <= 7) return `(${ddd}) ${firstPart}`;
  return `(${ddd}) ${firstPart}-${lastPart}`;
};

const Profile: React.FC = () => {
  const navigate = useNavigate();
  const [searchParams, setSearchParams] = useSearchParams();
  const shell = useShellOutletContext();

  const [name, setName] = useState<string>('');
  const [email, setEmail] = useState<string>('');
  // Chave Pix: o tipo escolhido, o texto como aparece na tela (com máscara) e, quando a chave gravada não serve (o
  // servidor disse `invalid`), o valor antigo, que segue como está até a pessoa escolher um tipo e digitar de novo.
  const [pixType, setPixType] = useState<PixKeyType | ''>('');
  const [pixText, setPixText] = useState<string>('');
  const [pixLegacy, setPixLegacy] = useState<string | null>(null);
  const [pixError, setPixError] = useState<string | null>(null);
  const [whatsapp, setWhatsapp] = useState<string>('');
  const [notifyWhatsapp, setNotifyWhatsapp] = useState<boolean>(false);
  // `null` até ler o perfil: se a leitura falhar, o PUT não manda o campo e o servidor mantém a escolha de quem salva.
  const [shareContact, setShareContact] = useState<boolean | null>(null);
  const [avatarUrl, setAvatarUrl] = useState<string | null>(null);
  const [photoUploading, setPhotoUploading] = useState<boolean>(false);
  const [photoFeedback, setPhotoFeedback] = useState<{ severity: 'success' | 'error'; text: string } | null>(null);
  const fileInputRef = useRef<HTMLInputElement>(null);
  const [hasPassword, setHasPassword] = useState<boolean>(true);
  const [accountDialog, setAccountDialog] = useState<AccountActionMode | null>(null);
  const [loading, setLoading] = useState<boolean>(true);
  const [submitting, setSubmitting] = useState<boolean>(false);
  const [linking, setLinking] = useState<boolean>(false);
  const [error, setError] = useState<string | null>(null);
  const [success, setSuccess] = useState<boolean>(false);
  const [linkedOpen, setLinkedOpen] = useState<boolean>(false);
  const [linkedSeverity, setLinkedSeverity] = useState<'success' | 'error'>('success');
  const [linkedText, setLinkedText] = useState<string>('');

  useEffect(() => {
    const token = localStorage.getItem('accessToken');
    axios
      .get<{
        name: string;
        email: string;
        pix: string | null;
        pix_status?: PixStatus;
        whatsapp: string | null;
        notify_whatsapp: boolean;
        share_contact?: boolean;
        avatar_url: string | null;
        has_password?: boolean;
      }>(`${API_BASE_URL}/api/me`, { headers: { Authorization: token ? `Bearer ${token}` : '' } })
      .then(res => {
        setName(res.data.name);
        setEmail(res.data.email);

        // Quem diz se a chave gravada é válida é o servidor (`pix_status`): 11 dígitos têm a forma de um CPF mesmo
        // quando são um celular antigo, e só ele confere os dígitos verificadores. Sem o campo (API antiga), vale a forma.
        const stored = (res.data.pix ?? '').trim();
        const status: PixStatus =
          res.data.pix_status ?? (stored === '' ? 'none' : inferPixKeyType(stored) ? 'ok' : 'invalid');
        const type = status === 'ok' ? inferPixKeyType(stored) : null;
        if (type) {
          setPixType(type);
          setPixText(displayStoredPixKey(type, stored));
        } else if (status !== 'none') {
          setPixLegacy(stored);
        }
        setWhatsapp(res.data.whatsapp ?? '');
        setNotifyWhatsapp(res.data.notify_whatsapp ?? false);
        // Sem o campo (API antiga), a escolha é Sim, o padrão de todo mundo.
        setShareContact(res.data.share_contact ?? true);
        setAvatarUrl(res.data.avatar_url ?? null);
        // Sem o campo (API antiga) vale a senha; só `false` troca a confirmação para o e-mail.
        setHasPassword(res.data.has_password !== false);
      })
      .catch(err => {
        console.error('Erro ao carregar perfil:', err);
        if (err.response?.status === 401) {
          navigate('/', { replace: true });
          return;
        }
        setError('Falha ao carregar seus dados.');
      })
      .finally(() => setLoading(false));
  }, [navigate]);

  useEffect(() => {
    const linked = searchParams.get('linked');
    if (linked === 'success') {
      setLinkedSeverity('success');
      setLinkedText('Conta Google vinculada com sucesso.');
      setLinkedOpen(true);
      setSearchParams({}, { replace: true });
    } else if (linked === 'error') {
      setLinkedSeverity('error');
      setLinkedText('Não foi possível vincular sua conta Google.');
      setLinkedOpen(true);
      setSearchParams({}, { replace: true });
    }
  }, [searchParams, setSearchParams]);

  const handleLinkGoogle = async () => {
    setLinking(true);
    const token = localStorage.getItem('accessToken');
    try {
      const res = await axios.get<{ url: string }>(`${API_BASE_URL}/api/user/google/redirect-url`, {
        headers: { Authorization: token ? `Bearer ${token}` : '' }
      });
      window.location.href = res.data.url;
    } catch (err) {
      console.error('Erro ao iniciar vínculo com o Google:', err);
      setLinkedSeverity('error');
      setLinkedText('Não foi possível iniciar o vínculo com o Google.');
      setLinkedOpen(true);
      setLinking(false);
    }
  };

  const handlePhotoSelected = async (e: React.ChangeEvent<HTMLInputElement>) => {
    const file = e.target.files?.[0];
    e.target.value = ''; // permite reenviar o mesmo arquivo depois
    if (!file) return;

    setPhotoUploading(true);
    const token = localStorage.getItem('accessToken');
    try {
      const form = new FormData();
      form.append('foto', file);
      const res = await axios.post<{ avatar_url: string | null }>(`${API_BASE_URL}/api/user/photo`, form, {
        headers: { Authorization: token ? `Bearer ${token}` : '' }
      });
      setAvatarUrl(res.data.avatar_url ?? null);
      setPhotoFeedback({ severity: 'success', text: 'Foto atualizada com sucesso.' });
    } catch (err) {
      // O servidor recusa formato fora de JPG, PNG, GIF e WEBP com 422 `{errors: {foto: [...]}}`: mostra o motivo
      // dele em vez do texto genérico (feature 20261116-endurecer-upload-de-foto-de-perfil, TASK-650, D5-A).
      setPhotoFeedback({
        severity: 'error',
        text: apiErrorMessage(err, 'Não foi possível enviar a foto. Tente novamente.')
      });
    } finally {
      setPhotoUploading(false);
    }
  };

  const handleRemovePhoto = async () => {
    setPhotoUploading(true);
    const token = localStorage.getItem('accessToken');
    try {
      const res = await axios.delete<{ avatar_url: string | null }>(`${API_BASE_URL}/api/user/photo`, {
        headers: { Authorization: token ? `Bearer ${token}` : '' }
      });
      setAvatarUrl(res.data.avatar_url ?? null);
      setPhotoFeedback({ severity: 'success', text: 'Foto removida.' });
    } catch {
      setPhotoFeedback({ severity: 'error', text: 'Não foi possível remover a foto. Tente novamente.' });
    } finally {
      setPhotoUploading(false);
    }
  };

  const handlePixTypeChange = (type: PixKeyType) => {
    // Sem tipo ainda, o texto a aproveitar é o da chave antiga (se houver); com tipo, é o que está no campo.
    const from = pixType === '' ? null : pixType;
    const text = pixType === '' ? pixLegacy ?? '' : pixText;
    setPixText(convertPixKeyText(from, type, text));
    setPixType(type);
    setPixError(null);
  };

  const handlePixTextChange = (typed: string) => {
    if (pixType === '') return;
    setPixText(maskPixKey(pixType, typed));
    setPixError(null);
  };

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();

    // A API recebe só a forma limpa da chave (dígitos, +55…, minúsculas). Sem tipo escolhido, ou não há chave ou é a
    // chave antiga, que segue como está (o servidor a aceita enquanto não for trocada).
    let pix: string | null;
    if (pixType === '') {
      pix = pixLegacy;
    } else if (pixText.trim() === '') {
      pix = null;
    } else if (!isCompletePixKey(pixType, pixText)) {
      setPixError(PIX_KEY_INCOMPLETE_MESSAGE[pixType]);
      return;
    } else {
      pix = toStoredPixKey(pixType, pixText);
    }

    setSubmitting(true);
    setError(null);

    const token = localStorage.getItem('accessToken');
    try {
      const res = await axios.put<{ pix_status?: PixStatus }>(
        `${API_BASE_URL}/api/user/profile`,
        {
          name,
          email,
          pix,
          whatsapp: whatsapp || null,
          notify_whatsapp: notifyWhatsapp,
          ...(shareContact === null ? {} : { share_contact: shareContact }),
        },
        { headers: { Authorization: token ? `Bearer ${token}` : '' } }
      );
      // O aviso do topo vive no shell, que só leu `/api/me` ao abrir: conta a ele a situação da chave que acabou de
      // ser salva, em vez de recarregar tudo. Sem o campo na resposta (API antiga) ou fora do shell, nada a avisar.
      if (res.data.pix_status) shell?.onPixStatusChange(res.data.pix_status);
      // Com um tipo escolhido, o que foi gravado passou pela validação do servidor: a chave antiga ficou para trás.
      if (pixType !== '') setPixLegacy(null);
      setSuccess(true);
    } catch (err) {
      const message = (err as { response?: { data?: { errors?: Record<string, string[]> } } })?.response?.data?.errors;
      setError(message ? Object.values(message).flat().join(' ') : 'Erro ao salvar perfil. Tente novamente.');
    } finally {
      setSubmitting(false);
    }
  };

  if (loading) {
    return (
      <Box display="flex" justifyContent="center" mt={4}>
        <CircularProgress />
      </Box>
    );
  }

  return (
    <>
      <Card elevation={3} sx={{ borderRadius: 2, maxWidth: 520, mx: 'auto' }}>
        <CardContent sx={{ p: 4 }}>
          <Box display="flex" flexDirection="column" alignItems="center" gap={1} mb={3}>
            <Box sx={{ position: 'relative', width: 72, height: 72 }}>
              <Avatar src={avatarUrl ?? undefined} sx={{ width: 72, height: 72 }}>
                {getInitials(name)}
              </Avatar>
              {photoUploading && (
                <CircularProgress size={72} sx={{ position: 'absolute', top: 0, left: 0 }} />
              )}
            </Box>
            <Box display="flex" gap={1}>
              <Button size="small" onClick={() => fileInputRef.current?.click()} disabled={photoUploading}>
                Alterar foto
              </Button>
              {avatarUrl && (
                <Button size="small" color="error" onClick={handleRemovePhoto} disabled={photoUploading}>
                  Remover foto
                </Button>
              )}
            </Box>
            <input
              ref={fileInputRef}
              type="file"
              accept="image/*"
              hidden
              onChange={handlePhotoSelected}
            />
          </Box>

          {error && <Typography color="error" sx={{ mb: 2 }}>{error}</Typography>}

          <Box component="form" onSubmit={handleSubmit}>
            <TextField
              label="Nome"
              value={name}
              onChange={e => setName(e.target.value)}
              fullWidth
              margin="normal"
              required
            />
            <TextField
              label="E-mail"
              type="email"
              value={email}
              onChange={e => setEmail(e.target.value)}
              fullWidth
              margin="normal"
              required
            />
            {pixLegacy !== null && (
              <Alert severity="warning" sx={{ mt: 2, overflowWrap: 'anywhere' }}>
                <Typography variant="body2">
                  Sua chave Pix não está em um formato válido. Escolha o tipo e digite de novo.
                </Typography>
                <Typography variant="body2">Chave atual: {pixLegacy}</Typography>
              </Alert>
            )}
            <TextField
              select
              id="pix-key-type"
              label="Tipo da chave"
              value={pixType}
              onChange={e => handlePixTypeChange(e.target.value as PixKeyType)}
              fullWidth
              margin="normal"
            >
              {PIX_KEY_TYPE_OPTIONS.map(option => (
                <MenuItem key={option.value} value={option.value}>
                  {option.label}
                </MenuItem>
              ))}
            </TextField>
            <TextField
              label="Chave Pix (opcional)"
              value={pixText}
              onChange={e => handlePixTextChange(e.target.value)}
              disabled={pixType === ''}
              placeholder={pixType === '' ? undefined : PIX_KEY_PLACEHOLDER[pixType]}
              inputProps={pixType === '' ? undefined : { inputMode: PIX_KEY_INPUT_MODE[pixType] }}
              error={pixError !== null}
              helperText={pixError ?? (pixType === '' ? 'Escolha o tipo da chave para preencher.' : undefined)}
              fullWidth
              margin="normal"
            />
            <TextField
              label="WhatsApp (opcional)"
              placeholder="(71) 99999-9999"
              value={whatsapp}
              onChange={e => setWhatsapp(formatWhatsapp(e.target.value))}
              fullWidth
              margin="normal"
            />
            <FormControlLabel
              control={
                <Checkbox
                  checked={notifyWhatsapp}
                  onChange={e => setNotifyWhatsapp(e.target.checked)}
                />
              }
              label="Receber notificações pelo WhatsApp"
            />
            <Typography variant="subtitle2" sx={{ mt: 2 }}>
              Contato nos grupos
            </Typography>
            <FormControlLabel
              control={
                <Checkbox
                  checked={shareContact ?? true}
                  onChange={e => setShareContact(e.target.checked)}
                  inputProps={{ 'aria-describedby': 'share-contact-help' }}
                />
              }
              label="Mostrar meu Pix e WhatsApp aos membros dos meus grupos"
            />
            <Typography id="share-contact-help" variant="caption" color="text.secondary" component="p">
              Se você desligar, o app deixa de mostrar o seu Pix e o seu WhatsApp aos membros dos seus grupos. Seu e-mail e sua foto continuam visíveis.
              Qualquer pessoa dos seus grupos ainda consegue gerar um código de pagamento Pix para você, e esse código contém a sua chave.
            </Typography>
            <Box sx={{ mt: 3, display: 'flex', gap: 2 }}>
              <Button type="submit" variant="contained" color="primary" disabled={submitting}>
                Salvar
              </Button>
              <Button variant="outlined" onClick={handleLinkGoogle} disabled={linking}>
                Vincular conta Google
              </Button>
            </Box>
          </Box>

          {/*
            Fora do <form>: rever o consentimento não é um campo do perfil e
            não depende de "Salvar" — a escolha é gravada no próprio banner.
          */}
          <Divider sx={{ my: 3 }} />
          <Box>
            <Typography variant="subtitle2" gutterBottom>
              Privacidade
            </Typography>
            <Typography variant="body2" color="text.secondary" sx={{ mb: 1.5 }}>
              Você decide se o uso do app pode ser medido pelo Google Analytics. Dá para mudar
              de ideia quando quiser.
            </Typography>
            <Button variant="outlined" size="small" onClick={openConsentBanner}>
              Preferências de cookies
            </Button>
          </Box>
          <Divider sx={{ my: 3 }} />
          <Box>
            <Typography variant="subtitle2" gutterBottom>
              Desativar conta
            </Typography>
            <Typography variant="body2" color="text.secondary" sx={{ mb: 1.5 }}>
              Pausa a sua conta: você não consegue entrar e não recebe e-mail nem WhatsApp. Você continua nos
              grupos, com os seus dados como estão. Para voltar, use "Esqueci minha senha" ou entre com o Google.
            </Typography>
            <Button variant="outlined" size="small" onClick={() => setAccountDialog('deactivate')}>
              Desativar minha conta
            </Button>
          </Box>
          <Divider sx={{ my: 3 }} />
          <Box>
            <Typography variant="subtitle2" gutterBottom>
              Excluir conta definitivamente
            </Typography>
            <Typography variant="body2" color="text.secondary" sx={{ mb: 1.5 }}>
              Esta ação é imediata e não pode ser desfeita. Seus dados pessoais (nome, e-mail, Pix, WhatsApp, foto)
              são apagados. As despesas, parcelas e acertos em que você participou continuam nos grupos, e você passa
              a aparecer como "Conta excluída #&lt;número&gt;". Quem conhece o contexto de uma despesa ainda pode deduzir
              que era você.
            </Typography>
            <Button variant="outlined" color="error" size="small" onClick={() => setAccountDialog('delete')}>
              Excluir minha conta
            </Button>
          </Box>
        </CardContent>
      </Card>

      <AccountActionDialog
        open={accountDialog !== null}
        mode={accountDialog ?? 'delete'}
        hasPassword={hasPassword}
        onClose={() => setAccountDialog(null)}
        onDone={(mode) => {
          // Mesmo caminho de `auth/logout.ts`: o servidor já encerrou a sessão, falta limpar o navegador.
          localStorage.clear();
          navigate('/', {
            replace: true,
            state: {
              notice:
                mode === 'delete'
                  ? 'Conta excluída. Seus dados pessoais foram apagados.'
                  : 'Conta desativada. Para voltar, use "Esqueci minha senha" ou entre com o Google.',
            },
          });
        }}
      />

      <Snackbar
        open={success}
        autoHideDuration={4000}
        onClose={() => setSuccess(false)}
        anchorOrigin={{ vertical: 'bottom', horizontal: 'center' }}
      >
        <Alert onClose={() => setSuccess(false)} severity="success" variant="filled">
          Perfil atualizado com sucesso.
        </Alert>
      </Snackbar>

      <Snackbar
        open={linkedOpen}
        autoHideDuration={4000}
        onClose={() => setLinkedOpen(false)}
        anchorOrigin={{ vertical: 'bottom', horizontal: 'center' }}
      >
        <Alert onClose={() => setLinkedOpen(false)} severity={linkedSeverity} variant="filled">
          {linkedText}
        </Alert>
      </Snackbar>

      <Snackbar
        open={Boolean(photoFeedback)}
        autoHideDuration={4000}
        onClose={() => setPhotoFeedback(null)}
        anchorOrigin={{ vertical: 'bottom', horizontal: 'center' }}
      >
        <Alert
          onClose={() => setPhotoFeedback(null)}
          severity={photoFeedback?.severity ?? 'success'}
          variant="filled"
        >
          {photoFeedback?.text}
        </Alert>
      </Snackbar>
    </>
  );
};

export default Profile;
