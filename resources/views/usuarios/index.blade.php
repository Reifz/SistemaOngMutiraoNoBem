<x-app-layout>
    <div class="max-w-8xl mx-auto sm:px-6 lg:px-8 py-8" x-data="{ selectedUserName: '', deleteUrl: '' }">
        <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
            <div class="p-8 text-gray-900">
                
                <div class="flex justify-between items-center mb-8 pb-4 border-b page-heading">
                    <div>
                        <h2 class="text-xl font-bold text-multirao-roxo uppercase">Gestão de Usuários</h2>
                    </div>
                    <a href="{{ route('usuarios.create') }}" class="bg-multirao-roxo text-white font-bold py-2 px-6 rounded-md shadow hover:bg-opacity-90 transition flex items-center uppercase text-sm">
                        <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z"></path></svg>
                        Novo Usuário
                    </a>
                </div>

                @if(session('success'))
                    <div class="bg-green-100 border-l-4 border-green-500 text-green-700 p-4 mb-6" role="alert">
                        <p class="font-bold">Sucesso!</p>
                        <p>{{ session('success') }}</p>
                    </div>
                @endif

                @if(session('error'))
                    <div class="bg-red-100 border-l-4 border-red-500 text-red-700 p-4 mb-6" role="alert">
                        <p class="font-bold">Erro!</p>
                        <p>{{ session('error') }}</p>
                    </div>
                @endif

                <form action="{{ route('usuarios.index') }}" method="GET" class="filter-form bg-gray-50 rounded-lg border p-4 mb-6">
                    <div>
                        <label for="nome" class="block text-xs font-bold text-multirao-roxo uppercase mb-2">Nome</label>
                        <input id="nome" name="nome" type="text" value="{{ $nome }}" maxlength="255" placeholder="Buscar por nome..." class="w-full border-gray-300 rounded-md shadow-sm focus:border-multirao-roxo focus:ring-multirao-roxo text-sm">
                        <x-input-error :messages="$errors->get('nome')" class="mt-2" />
                    </div>
                    <div>
                        <label for="status" class="block text-xs font-bold text-multirao-roxo uppercase mb-2">Status</label>
                        <select id="status" name="status" class="w-full border-gray-300 rounded-md shadow-sm focus:border-multirao-roxo focus:ring-multirao-roxo text-sm">
                            <option value="ativos" @selected($status === 'ativos')>Ativos</option>
                            <option value="inativos" @selected($status === 'inativos')>Inativos</option>
                            <option value="todos" @selected($status === 'todos')>Todos</option>
                        </select>
                        <x-input-error :messages="$errors->get('status')" class="mt-2" />
                    </div>
                    <div class="filter-actions">
                        <button type="submit" class="bg-multirao-roxo text-white font-bold px-4 py-2 rounded-md text-sm hover:bg-opacity-90">Buscar</button>
                        <a href="{{ route('usuarios.index') }}" class="bg-white text-gray-600 border font-bold px-4 py-2 rounded-md text-sm hover:bg-gray-100">Limpar</a>
                    </div>
                </form>

                <div class="overflow-x-auto bg-gray-50 rounded-lg border">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-100">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-bold text-multirao-roxo uppercase tracking-wider">Nome / E-mail</th>
                                <th class="px-6 py-3 text-left text-xs font-bold text-multirao-roxo uppercase tracking-wider">Nível</th>
                                <th class="px-6 py-3 text-left text-xs font-bold text-multirao-roxo uppercase tracking-wider">Status</th>
                                <th class="px-6 py-3 text-center text-xs font-bold text-multirao-roxo uppercase tracking-wider">Ações</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-gray-200">
                            @forelse($users as $user)
                                <tr class="{{ !$user->ativo ? 'bg-gray-50 opacity-75' : '' }}">
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <div class="text-sm font-bold text-gray-900">{{ $user->name }}</div>
                                        <div class="text-xs text-gray-500">{{ $user->email }}</div>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <span class="px-2 inline-flex text-xs leading-5 font-bold rounded-full {{ $user->role === 'admin' ? 'bg-purple-100 text-purple-800' : 'bg-blue-100 text-blue-800' }} uppercase">
                                            {{ $user->role }}
                                        </span>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        @if($user->ativo)
                                            <span class="px-2 inline-flex text-xs leading-5 font-bold rounded-full bg-green-100 text-green-800 uppercase">Ativo</span>
                                        @else
                                            <span class="px-2 inline-flex text-xs leading-5 font-bold rounded-full bg-red-100 text-red-800 uppercase">Inativo</span>
                                        @endif
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-center text-sm font-medium">
                                        <div class="flex flex-wrap justify-center gap-2">
                                            <a href="{{ route('usuarios.edit', $user->id) }}" class="text-multirao-roxo hover:text-indigo-900 bg-multirao-amarelo px-3 py-1 rounded font-bold uppercase text-[10px]">
                                                Editar
                                            </a>
                                            
                                            <form action="{{ route('usuarios.toggle-status', $user->id) }}" method="POST" class="inline">
                                                @csrf
                                                <button type="submit" class="px-3 py-1 rounded font-bold uppercase text-[10px] {{ $user->ativo ? 'bg-red-50 text-red-600 border border-red-100' : 'bg-green-50 text-green-600 border border-green-100' }}">
                                                    {{ $user->ativo ? 'Inativar' : 'Ativar' }}
                                                </button>
                                            </form>
                                            @unless($user->is(auth()->user()))
                                                <button type="button"
                                                    x-on:click="selectedUserName = @js($user->name); deleteUrl = @js(route('usuarios.destroy', ['usuario' => $user->id, 'nome' => $nome, 'status' => $status])); $dispatch('open-modal', 'delete-user')"
                                                    class="text-red-700 bg-red-50 border border-red-200 px-3 py-1 rounded font-bold uppercase text-[10px] hover:bg-red-100">
                                                    Excluir
                                                </button>
                                            @endunless
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="px-6 py-10 text-center text-sm text-gray-500">Nenhum usuário encontrado com os filtros informados.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <div class="mt-6">
                    {{ $users->links() }}
                </div>

            </div>
        </div>

        <x-modal name="delete-user" maxWidth="lg" focusable>
            <form method="POST" x-bind:action="deleteUrl || '#'" class="p-6" role="dialog" aria-modal="true" aria-labelledby="delete-user-title">
                @csrf
                @method('DELETE')
                <h2 id="delete-user-title" class="text-lg font-bold text-multirao-roxo">Excluir este usuário?</h2>
                <p class="font-semibold text-gray-900 mt-3 break-words" x-text="selectedUserName"></p>
                <p class="mt-3 text-sm text-gray-600">Ele perderá o acesso ao sistema. Suas mensagens e registros anteriores serão mantidos.</p>
                <div class="mt-6 flex flex-wrap justify-end gap-3">
                    <x-secondary-button x-on:click="$dispatch('close')">Cancelar</x-secondary-button>
                    <x-danger-button x-bind:disabled="!deleteUrl">Excluir usuário</x-danger-button>
                </div>
            </form>
        </x-modal>
    </div>
</x-app-layout>
