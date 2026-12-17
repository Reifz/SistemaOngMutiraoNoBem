<?php

namespace App\Services\Importacao;

class ApresentadorAvisos
{
    private const CAMPOS = [
        'nome' => 'Nome', 'data_nascimento' => 'Data de nascimento', 'cor_raca' => 'Cor ou raça',
        'data_inscricao' => 'Data de inscrição', 'data_matricula' => 'Data de matrícula',
        'data_desligamento' => 'Data de desligamento', 'escola' => 'Nome da escola', 'serie' => 'Série escolar',
        'certidao_nascimento' => 'Certidão de nascimento', 'certidao_folha' => 'Folha da certidão',
        'certidao_livro' => 'Livro da certidão', 'cpf' => 'CPF', 'rg' => 'RG', 'naturalidade' => 'Cidade de nascimento',
        'sexo' => 'Sexo', 'esta_na_escola' => 'Se a criança frequenta a escola', 'possui_deficiencia' => 'Se a criança tem deficiência',
        'tipo_escola' => 'Tipo de escola', 'periodo_escolar' => 'Período escolar', 'parentesco' => 'Parentesco com a criança',
        'estado_civil' => 'Estado civil', 'grau_instrucao' => 'Escolaridade', 'tem_cadastro_unico' => 'Cadastro Único',
        'recebe_transferencia_renda' => 'Recebimento de benefício social', 'recebe_bpc' => 'Recebimento de BPC',
        'endereco' => 'Endereço', 'complemento' => 'Complemento do endereço', 'cep' => 'CEP', 'bairro' => 'Bairro',
        'ponto_referencia' => 'Ponto de referência', 'numero_comodos' => 'Quantidade de cômodos',
        'numero_moradores' => 'Quantidade de moradores', 'situacao_habitacional' => 'Situação habitacional', 'condicao_moradia' => 'Condição da moradia',
        'grau_parentesco' => 'Parentesco', 'estuda' => 'Se estuda', 'inserido_cca' => 'Participação em CCA',
        'profissao' => 'Profissão', 'renda' => 'Renda', 'fatores_risco' => 'Situações de vulnerabilidade',
        'apelidos' => 'Apelidos', 'apelidos_indesejados' => 'Apelidos que incomodam a criança',
        'responsavel_rotina' => 'Quem cuida da rotina', 'motivo_responsavel_rotina' => 'Motivo da escolha de quem cuida da rotina',
        'parentes_proximos' => 'Presença de parentes por perto', 'situacao_pais' => 'Situação dos pais',
        'dinamica_guarda_convivencia' => 'Guarda e convivência familiar', 'idade_entrada_escola' => 'Idade de entrada na escola',
        'frequentou_educacao_infantil' => 'Participação na educação infantil', 'reprovado' => 'Reprovações escolares', 'reforco' => 'Reforço escolar',
        'dificuldade_aprendizagem' => 'Dificuldades de aprendizagem', 'problema_professores' => 'Convivência com professores',
        'comportamento_escola' => 'Comportamento na escola', 'queixas_problemas_escola' => 'Dificuldades na escola',
        'desejada' => 'Se a criança foi desejada', 'causou_transtorno_pais' => 'Mudanças na vida dos pais',
        'problemas_desenvolvimento' => 'Desenvolvimento da criança', 'tratamento_especializado' => 'Tratamentos especializados',
        'problemas_saude_especificos' => 'Acompanhamentos de saúde', 'fator_marcante' => 'Acontecimentos marcantes',
        'relacao_familiares' => 'Convivência com a família', 'atitude_pais_limites' => 'Como os responsáveis colocam limites',
        'reacao_crianca_limites' => 'Reação da criança aos limites', 'protege_crianca' => 'Quem protege a criança',
        'auxilia_estudos' => 'Quem ajuda nos estudos', 'responsabilidades_casa' => 'Tarefas em casa',
        'relacao_colegas' => 'Convivência com colegas', 'gosta_na_crianca' => 'Qualidades destacadas pela família',
        'desagrada_na_crianca' => 'Preocupações da família', 'caracteristicas_crianca' => 'Características da criança',
        'dificuldades_especificas' => 'Dificuldades de fala, movimento, visão ou audição',
    ];

    /** Present both new warnings and warnings already saved in audit logs. */
    public static function agrupar(array $avisos): array
    {
        $grupos = [];
        foreach ($avisos as $aviso) {
            if (! is_string($aviso)) {
                continue;
            }
            if (preg_match('/: (child|guardian|housing|family|parents|contacts|answers)\.(?:\d+\.)?([a-z_]+) — (.+) Valor adotado: (.+)\.$/u', $aviso, $recovery)) {
                $group = match ($recovery[1]) {
                    'child' => 'Dados da criança', 'guardian', 'parents' => 'Responsável',
                    'housing' => 'Moradia', 'family' => 'Pessoas que moram com a criança',
                    'contacts' => 'Contatos', 'answers' => 'Saúde, desenvolvimento e convivência',
                };
                $grupos[$group][] = (self::CAMPOS[$recovery[2]] ?? 'Informação da ficha').' — '.$recovery[3].' Valor adotado: '.$recovery[4];
                continue;
            }
            if (str_contains($aviso, 'preservado')) {
                $grupos['Sobre a ficha original'][] = 'As observações e os acompanhamentos continuam disponíveis no arquivo original';

                continue;
            }
            if (str_contains($aviso, 'Consentimento LGPD')) {
                $grupos['Documentos e autorizações'][] = 'Os documentos não foram exigidos para esta importação';
                $grupos['Documentos e autorizações'][] = 'A ficha não informa a autorização para uso dos dados pessoais';

                continue;
            }
            if (str_contains($aviso, 'campo de e-mail')) {
                $grupos['Responsável'][] = 'E-mail';

                continue;
            }
            if (preg_match('/: contato (.+?) não informado/u', $aviso, $contato)) {
                $grupos['Contatos'][] = match ($contato[1]) {
                    'Celular' => 'Celular', 'Residência' => 'Telefone residencial', 'Trabalho' => 'Telefone do trabalho',
                    'Recado' => 'Telefone para recados', default => 'Telefone adicional',
                };

                continue;
            }
            if (preg_match('/^([^!]+)!([^ ]+): ([a-z_]+) /u', $aviso, $campo) && isset(self::CAMPOS[$campo[3]])) {
                $grupo = match (true) {
                    str_contains($aviso, 'do familiar') => 'Pessoas que moram com a criança',
                    str_starts_with($campo[1], '2.') => 'Saúde, desenvolvimento e convivência',
                    array_key_exists($campo[3], MapeadorFicha::MORADIA) || in_array($campo[3], ['situacao_habitacional', 'condicao_moradia']) => 'Moradia',
                    in_array($campo[2], array_values(MapeadorFicha::RESPONSAVEL)) || in_array($campo[3], ['estado_civil', 'grau_instrucao', 'tem_cadastro_unico', 'recebe_transferencia_renda', 'recebe_bpc']) => 'Responsável',
                    default => 'Dados da criança',
                };
                $grupos[$grupo][] = self::CAMPOS[$campo[3]];

                continue;
            }
            $grupos['Outras informações'][] = 'Há informações complementares para conferir na ficha original';
        }

        return array_map(fn ($campos) => array_values(array_unique($campos)), $grupos);
    }
}
