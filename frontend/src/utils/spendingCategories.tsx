import type { SvgIconComponent } from '@mui/icons-material';
import CelebrationOutlinedIcon from '@mui/icons-material/CelebrationOutlined';
import DirectionsCarOutlinedIcon from '@mui/icons-material/DirectionsCarOutlined';
import HelpOutlineIcon from '@mui/icons-material/HelpOutline';
import HomeOutlinedIcon from '@mui/icons-material/HomeOutlined';
import LocalHospitalOutlinedIcon from '@mui/icons-material/LocalHospitalOutlined';
import MoreHorizOutlinedIcon from '@mui/icons-material/MoreHorizOutlined';
import RestaurantOutlinedIcon from '@mui/icons-material/RestaurantOutlined';
import type { SpendingCategoryFilter } from '../types/spending';

/** Chave da paleta do tema usada pela categoria; `neutral` é o visual de "Categoria não informada". */
export type SpendingCategoryTone = 'warning' | 'primary' | 'secondary' | 'error' | 'success' | 'info' | 'neutral';

export type SpendingCategoryStyle = { Icon: SvgIconComponent; tone: SpendingCategoryTone };

/**
 * Ícone e cor de cada categoria de Meus gastos: só apresentação, por isso mora no front e não vem da API. As
 * cores são chaves da paleta do tema (nunca hexadecimal), então o tema claro e o escuro funcionam sozinhos. A
 * categoria nunca depende só da cor: o nome sempre acompanha o ícone. `Record` sobre o tipo da API faz o
 * `tsc` falhar se uma categoria nova ficar sem estilo.
 *
 * docs/feature/20261211-meus-gastos-extrato-e-por-categoria/plan.md §6
 */
export const CATEGORY_STYLE: Record<SpendingCategoryFilter, SpendingCategoryStyle> = {
  food: { Icon: RestaurantOutlinedIcon, tone: 'warning' },
  housing: { Icon: HomeOutlinedIcon, tone: 'primary' },
  transport: { Icon: DirectionsCarOutlinedIcon, tone: 'secondary' },
  health: { Icon: LocalHospitalOutlinedIcon, tone: 'error' },
  leisure: { Icon: CelebrationOutlinedIcon, tone: 'success' },
  other: { Icon: MoreHorizOutlinedIcon, tone: 'info' },
  none: { Icon: HelpOutlineIcon, tone: 'neutral' }
};

/** O estilo de uma categoria; `null` (item sem categoria) vale `none`. */
export const categoryStyleOf = (category: SpendingCategoryFilter | null): SpendingCategoryStyle =>
  CATEGORY_STYLE[category ?? 'none'];
