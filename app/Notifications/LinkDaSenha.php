<?php

namespace App\Notifications;

use App\Models\Usuario;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * O link para criar (convite de usuário novo) ou trocar (esqueci a senha) a senha do Ecossistema.
 */
class LinkDaSenha extends Notification
{
    public function __construct(public string $token, public bool $convite = false) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(Usuario $usuario): MailMessage
    {
        $url = url(route('password.reset', ['token' => $this->token, 'email' => $usuario->email], false));
        $validade = $this->convite ? '3 dias' : '60 minutos';

        return (new MailMessage)
            ->subject($this->convite ? 'Seu acesso ao Ecossistema da MarkCel' : 'Troca de senha do Ecossistema')
            ->greeting("Olá, {$usuario->nome}!")
            ->line($this->convite
                ? 'Você foi cadastrado no Ecossistema da MarkCel. Crie a sua senha pelo botão abaixo; no primeiro acesso, você vai ativar a verificação em duas etapas.'
                : 'Recebemos um pedido para trocar a sua senha do Ecossistema.')
            ->action($this->convite ? 'Criar a senha' : 'Trocar a senha', $url)
            ->line("O link vale por {$validade}.")
            ->line($this->convite ? 'Se você não esperava este convite, ignore este e-mail.' : 'Se não foi você, ignore este e-mail: a senha continua a mesma.')
            ->salutation('Equipe MarkCel');
    }
}
