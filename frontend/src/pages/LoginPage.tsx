import React, { useEffect, useState } from 'react';
import Box from '@mui/material/Box';
import { useLocation, useNavigate, useSearchParams } from 'react-router-dom';
import { API_BASE_URL } from '../config';
import { trackEvent } from '../analytics/trackEvent';
import { setSession } from '../auth/session';
import type { GoogleExchangeResponse } from '../types/auth';
import LoginBrandingPanel from './login/LoginBrandingPanel';
import LoginFormCard from './login/LoginFormCard';
import LoginPageFooter from './login/LoginPageFooter';

export default function LoginPage() {
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [error, setError] = useState<string | null>(null);
  const navigate = useNavigate();
  const location = useLocation();
  const notice = (location.state as { notice?: string } | null)?.notice ?? null;
  const [searchParams, setSearchParams] = useSearchParams();

  useEffect(() => {
    const code = searchParams.get('google_code');
    const hasError = searchParams.get('google_error');

    if (code) {
      setSearchParams({}, { replace: true });
      fetch(`${API_BASE_URL}/api/auth/google/exchange?code=${encodeURIComponent(code)}`)
        .then(async (res) => {
          if (!res.ok) {
            throw new Error('Falha ao trocar o código do Google pelo token.');
          }
          const data: GoogleExchangeResponse = await res.json();
          setSession(data);
          // A conta é criada dentro do login por Google: só `new_user` distingue cadastro de login.
          if (data.new_user === true) {
            trackEvent('sign_up', { method: 'google' });
          }
          navigate('/painel');
        })
        .catch(() => {
          setError('Não foi possível concluir o login com o Google. Tente novamente.');
        });
    } else if (hasError) {
      setSearchParams({}, { replace: true });
      setError('Não foi possível entrar com o Google. Tente novamente.');
    }
  }, [searchParams, setSearchParams, navigate]);

  const handleSubmit = async (event: React.FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    setError(null);
    try {
      const res = await fetch(`${API_BASE_URL}/api/login`, {
        method: 'POST',
        credentials: 'include',    // para mandar cookies/token de sessão
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ email, password }),
      });

      if (!res.ok) {
        if (res.status === 401 || res.status === 422) {
          setError('E-mail ou senha inválidos.');
        } else {
          let message = 'Não foi possível fazer login. Tente novamente em instantes.';
          try {
            const data = await res.json();
            if (typeof data?.error === 'string' && data.error) {
              message = data.error;
            }
          } catch {
            // corpo sem JSON válido: mantém a mensagem genérica
          }
          setError(message);
        }
        return;
      }

      const data = await res.json();
      localStorage.setItem('accessToken', data.access_token);
      localStorage.setItem('refreshToken', data.refresh_token);

      navigate('/painel');
    } catch (err) {
      console.error('Falha no login:', err);
      setError('Não foi possível fazer login. Verifique sua conexão e tente novamente.');
    }
  };

  return (
    <Box sx={{ minHeight: '100vh', display: 'flex', flexDirection: 'column' }}>
      <Box sx={{ display: 'flex', flex: 1, position: 'relative' }}>
        <LoginBrandingPanel />

        <Box
          sx={{
            flex: 1,
            display: 'flex',
            alignItems: 'center',
            justifyContent: 'center',
            p: 3,
          }}
        >
          <LoginFormCard
            email={email}
            password={password}
            error={error}
            notice={notice}
            onEmailChange={setEmail}
            onPasswordChange={setPassword}
            onSubmit={handleSubmit}
          />
        </Box>
      </Box>

      <LoginPageFooter />
    </Box>
  );
}
