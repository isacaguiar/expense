<?php

namespace App\Http\Controllers;

use App\Helpers\PixPayload;
use App\Models\User;
use App\Support\PixKey;
use Endroid\QrCode\Builder\Builder;
use Illuminate\Http\Request;

class PixController extends Controller
{
    /**
     * Gera um QR Code e Copia e Cola Pix com base na chave do usuário
     */
    public function gerarPix(Request $request)
    {
        $authUser = auth()->user();
        $user = User::where('email', $request->email)->firstOrFail();

        if ($user->id !== $authUser->id && ! $this->compartilhaGrupo($authUser, $user)) {
            return response()->json(['message' => 'Você não tem permissão para gerar o Pix deste usuário.'], 403);
        }

        // A mesma normalização do `pix_status`: um e-mail antigo gravado com maiúsculas está certo e vai minúsculo
        // para o código; uma chave vazia ou só com espaços é "sem chave".
        $key = PixKey::normalize($user->pix);

        if ($key === null) {
            return response()->json(['message' => 'Usuário não tem chave Pix.'], 400);
        }

        // Depois do 403 e do 400, para quem não tem acesso não descobrir se a chave do outro é válida. Código gerado
        // com uma chave fora de CPF, CNPJ, celular, e-mail ou chave aleatória o banco recusa; melhor dizer isso aqui.
        if (! PixKey::isValid($key)) {
            return response()->json([
                'message' => $user->id === $authUser->id
                    ? 'Sua chave Pix parece inválida. Atualize no seu perfil.'
                    : "A chave Pix de {$user->name} parece inválida. Peça para revisar a chave no perfil.",
            ], 422);
        }

        $pix = (new PixPayload)
            ->setPixKey($key)
            ->setDescription('Pagamento via Pix')
            ->setMerchantName('Novemax')
            ->setMerchantCity('SAO PAULO')
            ->setAmount($request->valor)
            ->setTxid('NOVEMAX'.strtoupper(substr(md5(uniqid()), 0, 6)));

        $code = $pix->getPayload(); // Copia e cola

        $qr = Builder::create()
            ->data($code)
            ->size(300)
            ->margin(10)
            ->build();

        return response()->json([
            'qrcode' => 'data:image/png;base64,'.base64_encode($qr->getString()),
            'copiacola' => $code,
        ]);
    }

    /**
     * Só é possível gerar o Pix de outro usuário se ambos forem membros do mesmo grupo
     * (ou seja, existe uma despesa compartilhada que justifica a cobrança).
     */
    private function compartilhaGrupo(User $authUser, User $user): bool
    {
        return $authUser->groups()
            ->whereHas('members', fn ($q) => $q->where('user_id', $user->id))
            ->exists();
    }
}
