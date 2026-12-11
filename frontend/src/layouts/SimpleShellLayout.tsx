import React, { useEffect, useState } from 'react';
import axios from 'axios';
import Box from '@mui/material/Box';
import Container from '@mui/material/Container';
import { Outlet, useLocation, useNavigate } from 'react-router-dom';
import { API_BASE_URL } from '../config';
import Sidebar from './Sidebar';
import { simpleNavItems } from './simpleNavItems';
import GroupHeader from './group/GroupHeader';
import MobileNavDrawer from './MobileNavDrawer';
import PixKeyAlert from '../components/PixKeyAlert';
import type { PixStatus } from '../utils/pixKey';
import type { ShellOutletContext } from './shellOutletContext';

export default function SimpleShellLayout() {
  const location = useLocation();
  const navigate = useNavigate();
  const [userName, setUserName] = useState<string | null>(null);
  const [pixStatus, setPixStatus] = useState<PixStatus | null>(null);
  const [mobileNavOpen, setMobileNavOpen] = useState(false);

  useEffect(() => {
    const token = localStorage.getItem('accessToken');
    axios
      .get<{ name: string; email: string; pix_status?: PixStatus }>(`${API_BASE_URL}/api/me`, {
        headers: { Authorization: token ? `Bearer ${token}` : '' }
      })
      .then(res => {
        setUserName(res.data.name);
        setPixStatus(res.data.pix_status ?? null);
      })
      .catch(err => console.error('Erro ao carregar usuário logado:', err));
  }, []);

  const flatItems = simpleNavItems(navigate).flatMap(item => [item, ...(item.children ?? [])]);
  const activeItem = flatItems.find(item => item.to === location.pathname);
  const title = activeItem?.label ?? '';

  return (
    <Box sx={{ display: 'flex', minHeight: '100vh' }}>
      <Sidebar items={simpleNavItems(navigate)} />
      <MobileNavDrawer items={simpleNavItems(navigate)} open={mobileNavOpen} onClose={() => setMobileNavOpen(false)} />
      <Container component="main" sx={{ flex: 1, mt: { xs: 2, md: 4 }, mb: { xs: 2, md: 4 } }}>
        <GroupHeader
          title={title}
          groups={[]}
          groupId=""
          onGroupChange={() => {}}
          userName={userName}
          onMenuClick={() => setMobileNavOpen(true)}
        />
        <PixKeyAlert status={pixStatus} />
        <Outlet context={{ onPixStatusChange: setPixStatus } satisfies ShellOutletContext} />
      </Container>
    </Box>
  );
}
