import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import axios from 'axios';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import PixPaymentDialog from './PixPaymentDialog';

/**
 * Feature 20261129-adiantamento-de-parcela (TASK-703): o diálogo ganhou um passo seguinte opcional
 * (`onContinue`), usado pelo adiantamento. Sem ele o diálogo é o de sempre.
 */

vi.mock('axios');

const baseProps = { open: true, onClose: vi.fn(), targetEmail: 'maria@example.com', targetName: 'Maria', amount: 50 };

describe('PixPaymentDialog: passo seguinte opcional', () => {
  beforeEach(() => {
    vi.mocked(axios.get).mockReset();
    vi.mocked(axios.get).mockResolvedValue({ data: { qrcode: 'data:image/png;base64,AAAA', copiacola: '000201pix' } });
    vi.spyOn(console, 'error').mockImplementation(() => undefined);
  });

  it('shows no continue button by default', async () => {
    render(<PixPaymentDialog {...baseProps} />);

    await screen.findByText('Copiar código Pix');
    expect(screen.queryByRole('button', { name: 'Já paguei, enviar comprovante' })).not.toBeInTheDocument();
  });

  it('shows the continue button with the default label and calls onContinue', async () => {
    const onContinue = vi.fn();
    const user = userEvent.setup();
    render(<PixPaymentDialog {...baseProps} onContinue={onContinue} />);

    await user.click(await screen.findByRole('button', { name: 'Já paguei, enviar comprovante' }));

    expect(onContinue).toHaveBeenCalledTimes(1);
  });

  it('accepts a custom label', async () => {
    render(<PixPaymentDialog {...baseProps} onContinue={vi.fn()} continueLabel="Seguir" />);

    expect(await screen.findByRole('button', { name: 'Seguir' })).toBeInTheDocument();
  });

  it('keeps the continue button when the Pix fails to load', async () => {
    vi.mocked(axios.get).mockRejectedValue({ response: { data: { message: 'Pix fora do ar.' } } });
    render(<PixPaymentDialog {...baseProps} onContinue={vi.fn()} />);

    expect(await screen.findByText('Pix fora do ar.')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Já paguei, enviar comprovante' })).toBeInTheDocument();
  });
});
