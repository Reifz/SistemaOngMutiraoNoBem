const form = document.querySelector('[data-importacao-lote]');
if (form) {
    const input = form.querySelector('[type=file]');
    const controls = [...form.querySelectorAll('input, select, button')];
    const progress = document.createElement('p');
    progress.setAttribute('role', 'status');
    const list = document.createElement('ol');
    list.className = 'space-y-4 mt-4';
    form.after(progress, list);
    let rows = [];
    let busy = false;
    const add = (parent, tag, text, className = '') => {
        const node = document.createElement(tag);
        node.textContent = text;
        node.className = className;
        parent.append(node);
        return node;
    };
    const colorRow = (row, state) => {
        const colors = {
            success: ['border-green-500 bg-green-50', 'font-bold text-green-800'],
            error: ['border-red-500 bg-red-50', 'font-bold text-red-800'],
            pending: ['border-gray-200 bg-gray-50', 'text-gray-600'],
            processing: ['border-blue-400 bg-blue-50', 'font-bold text-blue-800'],
        };
        const [card, status] = colors[state];
        row.node.className = `border border-l-4 rounded p-4 break-words ${card}`;
        row.status.className = `mt-1 ${status}`;
    };
    input.addEventListener('change', () => {
        list.replaceChildren();
        progress.textContent = '';
        rows = [...input.files].map(file => {
            const node = add(list, 'li', '', 'border rounded p-4 break-words');
            add(node, 'p', file.name, 'font-bold');
            const status = add(node, 'p', 'Aguardando');
            const row = { file, node, status };
            colorRow(row, 'pending');
            return row;
        });
    });
    window.addEventListener('beforeunload', event => {
        if (busy) { event.preventDefault(); event.returnValue = ''; }
    });
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (busy || !form.reportValidity() || !rows.length) return;
        const year = form.elements.ano_letivo_id.value;
        const period = form.elements.periodo.value;
        const token = form.elements._token.value;
        busy = true;
        controls.forEach(control => { control.disabled = true; });
        let imported = 0, warnings = 0, failed = 0, unknown = 0, stopped = 0;
        try {
            for (const [index, row] of rows.entries()) {
                progress.textContent = `Processando ${index + 1} de ${rows.length}`;
                row.status.textContent = 'Processando';
                colorRow(row, 'processing');
                if (!/\.xlsx$/i.test(row.file.name) || row.file.size > 5 * 1024 * 1024) {
                    row.status.textContent = 'Falhou: selecione um arquivo .xlsx de até 5 MB.';
                    failed++;
                    colorRow(row, 'error');
                    continue;
                }
                const body = new FormData();
                body.append('_token', token);
                body.append('ano_letivo_id', year);
                body.append('periodo', period);
                body.append('arquivo', row.file);
                try {
                    const response = await fetch(form.action, {
                        method: 'POST', body, headers: { Accept: 'application/json' },
                    });
                    if ([401, 403, 419].includes(response.status) || response.redirected) {
                        row.status.textContent = 'Envios interrompidos: sessão expirada ou acesso negado. Entre novamente com uma conta autorizada.';
                        colorRow(row, 'error');
                        for (const pending of rows.slice(index + 1)) {
                            pending.status.textContent = 'Não enviado: acesso interrompido';
                            colorRow(pending, 'error');
                        }
                        stopped = rows.length - index;
                        break;
                    }
                    const data = await response.json();
                    if (response.status === 422 && data.errors) {
                        row.status.textContent = 'Falhou';
                        colorRow(row, 'error');
                        Object.values(data.errors).flat().forEach(message => add(row.node, 'p', message));
                        failed++;
                    } else if (response.status === 500 && data.message === 'A importação falhou e nenhum cadastro foi gravado. Tente novamente ou contate o administrador.') {
                        row.status.textContent = `Falhou: ${data.message}`;
                        colorRow(row, 'error');
                        failed++;
                    } else if (response.ok && Number.isInteger(data.id) && typeof data.nome === 'string' && Array.isArray(data.avisos) && data.links && data.conflitos_documentos && data.avisos_agrupados) {
                        const conflicts = Object.keys(data.conflitos_documentos);
                        const hasWarnings = data.avisos.length > 0 || conflicts.length > 0 || data.anamnese_pendente;
                        row.status.textContent = hasWarnings ? 'Importado com avisos' : 'Importado';
                        add(row.node, 'p', `${data.nome} (#${data.id}): matrícula registrada; ${data.anamnese_pendente ? 'anamnese pendente.' : 'anamnese concluída.'}`);
                        for (const [key, label] of [['historico', 'Ver cadastro e histórico'], ['editar', 'Conferir e corrigir cadastro']]) {
                            const url = new URL(data.links[key], location.href);
                            if (url.origin !== location.origin) throw new Error('Link inesperado');
                            const link = add(row.node, 'a', label, 'underline block text-multirao-roxo');
                            link.href = url.href;
                            link.target = '_blank';
                            link.rel = 'noopener';
                        }
                        if (conflicts.length) {
                            const box = add(row.node, 'div', '', 'bg-yellow-50 border-l-4 border-yellow-400 p-4 mt-3');
                            add(box, 'p', 'Documentos precisam de conferência', 'font-bold');
                            add(box, 'p', `${conflicts.join(' e ').toUpperCase()} da criança ficaram vazios por coincidirem com outro cadastro. Os valores originais estão no relatório da importação.`);
                        }
                        if (data.avisos.length) {
                            const details = add(row.node, 'details', '', 'bg-white rounded p-4 mt-3');
                            add(details, 'summary', 'Ver informações para conferir', 'font-bold cursor-pointer');
                            for (const [group, fields] of Object.entries(data.avisos_agrupados)) add(details, 'p', `${group}: ${fields.join('; ')}.`);
                            const technical = add(details, 'details', '', 'mt-3 text-sm');
                            add(technical, 'summary', 'Detalhes técnicos da leitura');
                            data.avisos.forEach(message => add(technical, 'p', message));
                        }
                        imported++;
                        colorRow(row, 'success');
                        if (hasWarnings) warnings++;
                    } else throw new Error('Resposta inesperada');
                } catch {
                    row.status.textContent = 'Resultado não confirmado. Confira o cadastro no sistema antes de reenviar.';
                    unknown++;
                    colorRow(row, 'error');
                }
            }
        } finally {
            progress.textContent = `Finalizado: ${imported} importado(s), ${warnings} com avisos, ${failed} falhou(ram), ${unknown} resultado(s) não confirmado(s), ${stopped} interrompido(s).`;
            busy = false;
            controls.forEach(control => { control.disabled = false; });
            // Keep the results visible, but require a new selection before another submission.
            input.value = '';
            rows = [];
        }
    });
}
