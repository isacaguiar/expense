<!DOCTYPE html>
<html lang="pt-br">
<head>
  <meta charset="UTF-8">
  <title>Conta excluída - Shared Expense</title>
  <style>
    body { background-color: #f2f4f8; font-family: 'Segoe UI', Helvetica, Arial, sans-serif; padding: 20px; }
    .container { background: #ffffff; border-radius: 8px; padding: 30px; max-width: 600px; margin: auto; box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05); }
    .logo { text-align: center; margin-bottom: 20px; }
    .logo img { height: 50px; }
    .button { display: inline-block; background-color: #0056d2; color: white; text-decoration: none; padding: 12px 24px; border-radius: 5px; margin-top: 20px; }
    .footer { margin-top: 40px; font-size: 12px; color: #999999; text-align: center; }
  </style>
</head>
<body>
  <div class="container">
    <div class="logo">
      <img src="{{ $message->embed(resource_path('images/mail/logo-expense.png')) }}" alt="Shared Expense">
    </div>

    <h2>Sua conta foi excluída</h2>

    <p>Olá {{ $name }},</p>

    <p>Sua conta foi excluída definitivamente a pedido seu. Seus dados pessoais foram apagados e não há como desfazer. Para usar o Shared Expense de novo, é preciso criar uma conta nova.</p>

    <p><strong>Se não foi você</strong> que pediu a exclusão, procure o suporte do Shared Expense pelo canal de contato do site o quanto antes.</p>

    <div class="footer">
      <p>Este é um aviso automático sobre a sua conta.</p>
      <p>© {{ now()->year }} Shared Expense</p>
    </div>
  </div>
</body>
</html>
