<?php

namespace App\Services;

use App\Models\LogAuditoria;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class UserDeletionService
{
    public function delete(User $user, User $actor): void
    {
        DB::transaction(function () use ($user, $actor) {
            $account = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $account->forceFill(['ativo' => false, 'remember_token' => null])->save();
            $account->delete();

            DB::table('sessions')->where('user_id', $account->id)->delete();

            LogAuditoria::create([
                'usuario_id' => $actor->id,
                'acao' => 'Acesso: Excluiu usuário',
                'tabela_afetada' => 'users',
                'registro_id' => $account->id,
                'detalhes' => 'Conta excluída com mensagens e histórico preservados.',
                'data_hora' => now(),
            ]);
        });
    }
}
