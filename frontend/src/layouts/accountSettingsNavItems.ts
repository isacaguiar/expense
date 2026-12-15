import PersonOutlineOutlinedIcon from '@mui/icons-material/PersonOutlineOutlined';
import LockOutlinedIcon from '@mui/icons-material/LockOutlined';
import type { GroupNavItem } from './group/GroupSidebar';

export function accountSettingsNavItems(): GroupNavItem[] {
  return [
    { label: 'Minha Conta', icon: PersonOutlineOutlinedIcon, to: '/profile' },
    { label: 'Alterar Senha', icon: LockOutlinedIcon, to: '/change-password' },
  ];
}
