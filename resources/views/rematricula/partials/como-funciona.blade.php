<section id="rematricula-help" x-show="helpOpen" x-transition style="display: none;" aria-labelledby="rematricula-help-title" class="mb-6 rounded-xl border border-indigo-200 bg-indigo-50 p-5 sm:p-6">
    <h3 id="rematricula-help-title" class="text-lg font-bold text-multirao-roxo">Como fazer a rematrícula</h3>
    <p class="mt-1 text-sm text-gray-600">Siga estes passos para preparar a criança para o novo ano.</p>
    <p class="mt-4 rounded-lg border border-indigo-200 bg-white p-4 text-sm leading-relaxed text-gray-700"><strong class="text-multirao-roxo">Vamos acompanhar um exemplo?</strong> Ana estava em uma turma em 2026 e vai continuar na ONG em 2027. Veja o que fazer em cada etapa. Os nomes, as datas e as turmas abaixo são fictícios, apenas para explicar.</p>
    @php
        $passos = [
            ['Prepare o ano', 'Em Gerenciar Períodos, cadastre o ano e a data de início da rematrícula (Dia de Virada).', 'Para preparar o ano da Ana, preencha Ano: 2027 e Dia de Virada: 10/01/2027. Depois, clique em Criar Período.'],
            ['Ative o ano certo', 'Clique em Ativar no ano que será usado. Confira o Ano Ativo no topo desta tela. A rematrícula fica disponível a partir da data configurada.', 'Clique em Ativar na linha de 2027. No topo da rematrícula aparecerá Ano Ativo: 2027. Neste exemplo, o preenchimento ficará disponível em 10/01/2027 ou depois.'],
            ['Inicie a rematrícula', 'Encontre a criança e clique em Iniciar Matrícula. Aparecem aqui as crianças que estavam em turma ou tinham matrícula concluída por importação no ano anterior cadastrado. Se a matrícula já foi iniciada, continue na etapa indicada.', 'Busque Ana. Se ela estiver Sem Matrícula, clique em Iniciar Matrícula 2027. O status mudará para Pendente Matrícula. Se essa etapa já estiver iniciada, siga para conferir os dados.'],
            ['Confira os dados', 'Use Atualizar Matrícula para revisar as informações. Se nada mudou, clique em Confirmar sem Alterar.', 'Ana mudou da Escola Sol para a Escola Primavera. Abra Atualizar Matrícula, confira as informações e salve a nova escola. Depois, a etapa será Pendente Anamnese.'],
            ['Confira as informações de saúde', 'Atualize a Anamnese, que é a ficha de saúde da criança. Se nada mudou, você também pode confirmar sem alterar.', 'A família confirmou que as informações de saúde da Ana continuam iguais. Clique em Confirmar sem Alterar nessa etapa. Ela ficará Rematriculada (Pronta), aguardando a escolha da turma.'],
            ['Escolha a turma', 'Depois dessas confirmações, a criança estará pronta para entrar em uma turma. Clique em Ir para Alocação de Turma para concluir.', 'Em Turmas, abra Turma B — Tarde e aloque Ana em uma vaga disponível. O status dela passará para Em Turma. Pronto: a rematrícula de 2027 está concluída.'],
        ];
    @endphp
    <ol class="mt-5 grid grid-cols-1 md:grid-cols-2 gap-4">
        @foreach($passos as [$titulo, $texto, $exemplo])
            <li class="flex items-start gap-3 rounded-lg border border-indigo-100 bg-white p-4">
                <span aria-hidden="true" class="shrink-0 flex h-8 w-8 items-center justify-center rounded-full bg-multirao-roxo text-white font-bold text-sm">{{ $loop->iteration }}</span>
                <div class="min-w-0">
                    <h4 class="font-bold text-multirao-roxo text-sm">{{ $titulo }}</h4>
                    <p class="mt-1 text-sm leading-relaxed text-gray-600">{{ $texto }}</p>
                    <div class="mt-3 rounded-lg border border-amber-100 bg-amber-50 p-3 text-sm leading-relaxed text-gray-700">
                        <p class="font-bold text-multirao-roxo">Na prática, com a Ana</p>
                        <p class="mt-1">{{ $exemplo }}</p>
                    </div>
                </div>
            </li>
        @endforeach
    </ol>
    <p class="mt-5 rounded-lg border-l-4 border-multirao-amarelo bg-white p-4 text-sm text-gray-700">O histórico dos anos anteriores continua salvo. Ativar um ano não conclui a rematrícula das crianças.</p>
</section>
