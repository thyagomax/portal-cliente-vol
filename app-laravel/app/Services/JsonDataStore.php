<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Schema;
use stdClass;

class JsonDataStore
{
    private const SECRET_PREFIX = 'enc:v1:';

    private string $basePath;

    public function __construct()
    {
        $this->basePath = base_path('../data');
    }

    private function syncByPrimary(string $table, string $primaryKey, array $rows, array $updateColumns): void
    {
        DB::transaction(function () use ($table, $primaryKey, $rows, $updateColumns): void {
            if (empty($rows)) {
                DB::table($table)->delete();
                return;
            }

            DB::table($table)->upsert($rows, [$primaryKey], $updateColumns);

            $keys = array_values(array_filter(array_map(
                fn ($row) => $row[$primaryKey] ?? null,
                $rows
            ), fn ($value) => $value !== null && $value !== ''));

            if (empty($keys)) {
                DB::table($table)->delete();
                return;
            }

            DB::table($table)->whereNotIn($primaryKey, $keys)->delete();
        });
    }

    public function readChamados(): array
    {
        $rows = DB::table('chamados')->orderBy('data_criacao')->get();
        $result = [];
        foreach ($rows as $row) {
            $item = (array) $row;
            $result[(string) $row->id] = $item;
        }
        return $result;
    }

    public function writeChamados(array $data): void
    {
        $rows = [];
        foreach ($data as $id => $item) {
            if (!is_array($item)) {
                continue;
            }
            $rows[] = [
                'id' => (string) ($item['id'] ?? $id),
                'tipo' => (string) ($item['tipo'] ?? 'Outros'),
                'descricao' => $item['descricao'] ?? null,
                'cliente_nome' => $item['cliente_nome'] ?? null,
                'cliente_cpf' => (string) ($item['cliente_cpf'] ?? ''),
                'contrato_id' => isset($item['contrato_id']) && $item['contrato_id'] !== '' ? (int) $item['contrato_id'] : null,
                'data_criacao' => $item['data_criacao'] ?? null,
                'status' => (string) ($item['status'] ?? 'aberto'),
                'cliente_telefone' => $item['cliente_telefone'] ?? null,
                'cliente_endereco' => $item['cliente_endereco'] ?? null,
            ];
        }
        $this->syncByPrimary('chamados', 'id', $rows, [
            'tipo',
            'descricao',
            'cliente_nome',
            'cliente_cpf',
            'contrato_id',
            'data_criacao',
            'status',
            'cliente_telefone',
            'cliente_endereco',
        ]);
    }

    public function readMensagens(): array
    {
        return DB::table('mensagens')->orderBy('data_envio')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
    }

    public function writeMensagens(array $data): void
    {
        $rows = [];
        foreach (array_values($data) as $item) {
            if (!is_array($item)) {
                continue;
            }
            $rows[] = [
                'id' => (string) ($item['id'] ?? uniqid()),
                'chamado_id' => (string) ($item['chamado_id'] ?? ''),
                'remetente' => (string) ($item['remetente'] ?? ''),
                'remetente_nome' => (string) ($item['remetente_nome'] ?? ''),
                'tipo' => (string) ($item['tipo'] ?? 'texto'),
                'data_envio' => $item['data_envio'] ?? null,
                'lida' => (bool) ($item['lida'] ?? false),
                'apagada' => (bool) ($item['apagada'] ?? false),
                'mensagem' => $item['mensagem'] ?? null,
                'arquivo_nome' => $item['arquivo_nome'] ?? null,
                'arquivo_url' => $item['arquivo_url'] ?? null,
                'arquivo_tipo' => $item['arquivo_tipo'] ?? null,
                'comando_tipo' => $item['comando_tipo'] ?? null,
                'comando_url' => $item['comando_url'] ?? null,
                'comando_texto' => $item['comando_texto'] ?? null,
            ];
        }
        $this->syncByPrimary('mensagens', 'id', $rows, [
            'chamado_id',
            'remetente',
            'remetente_nome',
            'tipo',
            'data_envio',
            'lida',
            'apagada',
            'mensagem',
            'arquivo_nome',
            'arquivo_url',
            'arquivo_tipo',
            'comando_tipo',
            'comando_url',
            'comando_texto',
        ]);
    }

    public function readHistorico(): array
    {
        $clientes = DB::table('historico_clientes')->get()->keyBy('cliente_cpf');
        $atendimentos = DB::table('historico_atendimentos')
            ->orderByDesc('data_encerramento')
            ->orderByDesc('data_criacao')
            ->get();
        $mensagens = DB::table('historico_mensagens')
            ->orderBy('data_envio')
            ->orderBy('id')
            ->get()
            ->groupBy('historico_atendimento_pk');

        $result = [];
        foreach ($clientes as $cpf => $cliente) {
            $result[(string) $cpf] = [
                'cliente_cpf' => (string) $cliente->cliente_cpf,
                'cliente_nome' => (string) ($cliente->cliente_nome ?? ''),
                'cliente_telefone' => (string) ($cliente->cliente_telefone ?? ''),
                'cliente_endereco' => (string) ($cliente->cliente_endereco ?? ''),
                'atendimentos' => [],
                'total_atendimentos' => (int) ($cliente->total_atendimentos ?? 0),
                'ultimo_contato' => $cliente->ultimo_contato,
            ];
        }

        foreach ($atendimentos as $at) {
            $cpf = (string) ($at->cliente_cpf ?? '');
            if ($cpf === '') {
                continue;
            }
            if (!isset($result[$cpf])) {
                $result[$cpf] = [
                    'cliente_cpf' => $cpf,
                    'cliente_nome' => '',
                    'cliente_telefone' => '',
                    'cliente_endereco' => '',
                    'atendimentos' => [],
                    'total_atendimentos' => 0,
                    'ultimo_contato' => null,
                ];
            }

            $msgs = [];
            foreach (($mensagens[$at->id] ?? []) as $m) {
                $msgs[] = [
                    'id' => (string) ($m->mensagem_id_original ?: $m->id),
                    'chamado_id' => (string) ($m->chamado_id ?? ''),
                    'remetente' => (string) ($m->remetente ?? ''),
                    'remetente_nome' => (string) ($m->remetente_nome ?? ''),
                    'tipo' => (string) ($m->tipo ?? 'texto'),
                    'mensagem' => $m->mensagem,
                    'data_envio' => $m->data_envio,
                    'lida' => (bool) ($m->lida ?? false),
                    'apagada' => (bool) ($m->apagada ?? false),
                    'arquivo_nome' => $m->arquivo_nome,
                    'arquivo_url' => $m->arquivo_url,
                    'arquivo_tipo' => $m->arquivo_tipo,
                    'comando_tipo' => $m->comando_tipo,
                    'comando_url' => $m->comando_url,
                    'comando_texto' => $m->comando_texto,
                ];
            }

            $result[$cpf]['atendimentos'][] = [
                'id' => (string) ($at->atendimento_id ?? ('HIS_' . $at->id)),
                'chamado_id' => (string) ($at->chamado_id ?? ''),
                'tipo' => (string) ($at->tipo ?? 'Outros'),
                'descricao_inicial' => (string) ($at->descricao_inicial ?? ''),
                'data_criacao' => $at->data_criacao,
                'data_encerramento' => $at->data_encerramento,
                'mensagens' => $msgs,
                'total_mensagens' => (int) ($at->total_mensagens ?? count($msgs)),
            ];
        }

        foreach ($result as &$cliente) {
            $cliente['total_atendimentos'] = count($cliente['atendimentos']);
        }
        unset($cliente);

        return $result;
    }

    public function writeHistorico(array $data): void
    {
        DB::transaction(function () use ($data): void {
            DB::table('historico_mensagens')->delete();
            DB::table('historico_atendimentos')->delete();
            DB::table('historico_clientes')->delete();

            foreach ($data as $cpfKey => $cliente) {
                if (!is_array($cliente)) {
                    continue;
                }
                $cpf = (string) ($cliente['cliente_cpf'] ?? $cpfKey);
                if ($cpf === '') {
                    continue;
                }

                DB::table('historico_clientes')->insert([
                    'cliente_cpf' => $cpf,
                    'cliente_nome' => (string) ($cliente['cliente_nome'] ?? ''),
                    'cliente_telefone' => (string) ($cliente['cliente_telefone'] ?? ''),
                    'cliente_endereco' => (string) ($cliente['cliente_endereco'] ?? ''),
                    'total_atendimentos' => count((array) ($cliente['atendimentos'] ?? [])),
                    'ultimo_contato' => $cliente['ultimo_contato'] ?? null,
                ]);

                foreach ((array) ($cliente['atendimentos'] ?? []) as $atendimento) {
                    if (!is_array($atendimento)) {
                        continue;
                    }
                    $pk = DB::table('historico_atendimentos')->insertGetId([
                        'atendimento_id' => (string) ($atendimento['id'] ?? ''),
                        'cliente_cpf' => $cpf,
                        'chamado_id' => (string) ($atendimento['chamado_id'] ?? ''),
                        'tipo' => (string) ($atendimento['tipo'] ?? 'Outros'),
                        'descricao_inicial' => $atendimento['descricao_inicial'] ?? null,
                        'data_criacao' => $atendimento['data_criacao'] ?? null,
                        'data_encerramento' => $atendimento['data_encerramento'] ?? null,
                        'total_mensagens' => (int) ($atendimento['total_mensagens'] ?? count((array) ($atendimento['mensagens'] ?? []))),
                    ]);

                    $rowsMsg = [];
                    foreach ((array) ($atendimento['mensagens'] ?? []) as $m) {
                        if (!is_array($m)) {
                            continue;
                        }
                        $rowsMsg[] = [
                            'historico_atendimento_pk' => $pk,
                            'mensagem_id_original' => (string) ($m['id'] ?? ''),
                            'chamado_id' => (string) ($m['chamado_id'] ?? ''),
                            'remetente' => (string) ($m['remetente'] ?? ''),
                            'remetente_nome' => (string) ($m['remetente_nome'] ?? ''),
                            'tipo' => (string) ($m['tipo'] ?? 'texto'),
                            'data_envio' => $m['data_envio'] ?? null,
                            'lida' => (bool) ($m['lida'] ?? false),
                            'apagada' => (bool) ($m['apagada'] ?? false),
                            'mensagem' => $m['mensagem'] ?? null,
                            'arquivo_nome' => $m['arquivo_nome'] ?? null,
                            'arquivo_url' => $m['arquivo_url'] ?? null,
                            'arquivo_tipo' => $m['arquivo_tipo'] ?? null,
                            'comando_tipo' => $m['comando_tipo'] ?? null,
                            'comando_url' => $m['comando_url'] ?? null,
                            'comando_texto' => $m['comando_texto'] ?? null,
                        ];
                    }
                    if (!empty($rowsMsg)) {
                        DB::table('historico_mensagens')->insert($rowsMsg);
                    }
                }
            }
        });
    }

    public function readLiberacoes(): array
    {
        $rows = DB::table('liberacoes')->orderBy('data')->get();
        $result = [];
        foreach ($rows as $row) {
            $key = (string) $row->cliente_cpf . '_' . (string) $row->contrato_id;
            $result[$key] ??= [];
            $result[$key][] = [
                'data' => $row->data,
                'protocolo' => (string) ($row->protocolo ?? ''),
            ];
        }
        return $result;
    }

    public function writeLiberacoes(array $data): void
    {
        $rows = [];
        foreach ($data as $chave => $items) {
            [$cpf, $contrato] = array_pad(explode('_', (string) $chave, 2), 2, '');
            if ($cpf === '') {
                continue;
            }
            foreach ((array) $items as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $rows[] = [
                    'cliente_cpf' => $cpf,
                    'contrato_id' => $contrato,
                    'data' => $item['data'] ?? null,
                    'protocolo' => (string) ($item['protocolo'] ?? uniqid('prot_')),
                ];
            }
        }
        DB::transaction(function () use ($rows): void {
            if (empty($rows)) {
                DB::table('liberacoes')->delete();
                return;
            }

            DB::table('liberacoes')->upsert($rows, ['protocolo'], [
                'cliente_cpf',
                'contrato_id',
                'data',
            ]);

            $protocolos = array_values(array_filter(array_map(
                fn ($row) => $row['protocolo'] ?? null,
                $rows
            )));
            DB::table('liberacoes')->whereNotIn('protocolo', $protocolos)->delete();
        });
    }

    public function readNotificacoes(): array
    {
        $notifs = DB::table('notificacoes')->orderByDesc('data_envio')->get();
        $leituras = DB::table('notificacoes_leituras')->get()->groupBy('notificacao_id');
        $excluidas = DB::table('notificacoes_excluidas')->get()->groupBy('notificacao_id');
        $result = [];

        foreach ($notifs as $n) {
            $mapLeituras = [];
            foreach (($leituras[$n->id] ?? []) as $l) {
                $mapLeituras[(string) $l->cliente_cpf] = [
                    'lida' => (bool) ($l->lida ?? false),
                    'data_leitura' => $l->data_leitura,
                ];
            }

            $mapExcluidas = [];
            foreach (($excluidas[$n->id] ?? []) as $e) {
                $mapExcluidas[(string) $e->cliente_cpf] = true;
            }

            $result[] = [
                'id' => (string) $n->id,
                'titulo' => (string) ($n->titulo ?? ''),
                'mensagem' => (string) ($n->mensagem ?? ''),
                'arquivo_url' => $n->arquivo_url,
                'remetente' => (string) ($n->remetente ?? ''),
                'remetente_nome' => (string) ($n->remetente_nome ?? ''),
                'data_envio' => $n->data_envio,
                'global' => (bool) ($n->global_flag ?? true),
                'leituras' => $mapLeituras,
                'excluidas' => empty($mapExcluidas) ? new stdClass() : $mapExcluidas,
            ];
        }

        return $result;
    }

    public function writeNotificacoes(array $data): void
    {
        $notifRows = [];
        $leiturasRows = [];
        $excluidasRows = [];
        $leiturasPorNotif = [];
        $excluidasPorNotif = [];

        foreach (array_values($data) as $n) {
            if (!is_array($n)) {
                continue;
            }

            $id = (string) ($n['id'] ?? uniqid('notif_'));
            $notifRows[] = [
                'id' => $id,
                'titulo' => (string) ($n['titulo'] ?? ''),
                'mensagem' => (string) ($n['mensagem'] ?? ''),
                'arquivo_url' => $n['arquivo_url'] ?? null,
                'remetente' => (string) ($n['remetente'] ?? ''),
                'remetente_nome' => (string) ($n['remetente_nome'] ?? ''),
                'data_envio' => $n['data_envio'] ?? null,
                'global_flag' => (bool) ($n['global'] ?? true),
            ];

            foreach ((array) ($n['leituras'] ?? []) as $cpf => $l) {
                if (!is_array($l)) {
                    continue;
                }
                $cpfKey = (string) $cpf;
                $leiturasRows[] = [
                    'notificacao_id' => $id,
                    'cliente_cpf' => $cpfKey,
                    'lida' => (bool) ($l['lida'] ?? false),
                    'data_leitura' => $l['data_leitura'] ?? null,
                ];
                $leiturasPorNotif[$id][] = $cpfKey;
            }

            $excluidas = $n['excluidas'] ?? [];
            if (is_array($excluidas)) {
                foreach ($excluidas as $cpf => $flag) {
                    if (!is_string($cpf) || $cpf === '') {
                        continue;
                    }
                    if ($flag) {
                        $excluidasRows[] = [
                            'notificacao_id' => $id,
                            'cliente_cpf' => $cpf,
                            'data_exclusao' => null,
                        ];
                        $excluidasPorNotif[$id][] = $cpf;
                    }
                }
            }
        }

        DB::transaction(function () use ($notifRows, $leiturasRows, $excluidasRows, $leiturasPorNotif, $excluidasPorNotif): void {
            if (empty($notifRows)) {
                DB::table('notificacoes_excluidas')->delete();
                DB::table('notificacoes_leituras')->delete();
                DB::table('notificacoes')->delete();
                return;
            }

            DB::table('notificacoes')->upsert($notifRows, ['id'], [
                'titulo',
                'mensagem',
                'arquivo_url',
                'remetente',
                'remetente_nome',
                'data_envio',
                'global_flag',
            ]);
            $notifIds = array_values(array_map(fn ($row) => (string) $row['id'], $notifRows));
            DB::table('notificacoes')->whereNotIn('id', $notifIds)->delete();
            DB::table('notificacoes_leituras')->whereNotIn('notificacao_id', $notifIds)->delete();
            DB::table('notificacoes_excluidas')->whereNotIn('notificacao_id', $notifIds)->delete();

            foreach ($notifIds as $id) {
                $cpfsLeituras = array_values(array_unique($leiturasPorNotif[$id] ?? []));
                if (empty($cpfsLeituras)) {
                    DB::table('notificacoes_leituras')->where('notificacao_id', $id)->delete();
                } else {
                    DB::table('notificacoes_leituras')
                        ->where('notificacao_id', $id)
                        ->whereNotIn('cliente_cpf', $cpfsLeituras)
                        ->delete();
                }

                $cpfsExcluidas = array_values(array_unique($excluidasPorNotif[$id] ?? []));
                if (empty($cpfsExcluidas)) {
                    DB::table('notificacoes_excluidas')->where('notificacao_id', $id)->delete();
                } else {
                    DB::table('notificacoes_excluidas')
                        ->where('notificacao_id', $id)
                        ->whereNotIn('cliente_cpf', $cpfsExcluidas)
                        ->delete();
                }
            }

            if (!empty($leiturasRows)) {
                DB::table('notificacoes_leituras')->upsert($leiturasRows, ['notificacao_id', 'cliente_cpf'], [
                    'lida',
                    'data_leitura',
                ]);
            }
            if (!empty($excluidasRows)) {
                DB::table('notificacoes_excluidas')->upsert($excluidasRows, ['notificacao_id', 'cliente_cpf'], [
                    'data_exclusao',
                ]);
            }
        });
    }

    public function uploadDir(): string
    {
        $dir = $this->basePath . '/uploads';
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        return $dir;
    }

    public function readMikrotikServers(): array
    {
        return DB::table('mikrotik_servers')->orderBy('id')->get()->map(function ($row) {
            $item = (array) $row;
            $item['senha'] = $this->decryptSecret((string) ($item['senha'] ?? ''));
            return $item;
        })->all();
    }

    public function writeMikrotikServers(array $data): void
    {
        $rows = [];
        foreach (array_values($data) as $srv) {
            if (!is_array($srv)) {
                continue;
            }
            $rows[] = [
                'id' => (int) ($srv['id'] ?? 0),
                'nome' => (string) ($srv['nome'] ?? ''),
                'ip' => (string) ($srv['ip'] ?? ''),
                'port' => (int) ($srv['port'] ?? 22),
                'usuario' => (string) ($srv['usuario'] ?? ''),
                'senha' => $this->encryptSecret((string) ($srv['senha'] ?? '')),
                'ativo' => (bool) ($srv['ativo'] ?? true),
            ];
        }
        $this->syncByPrimary('mikrotik_servers', 'id', $rows, [
            'nome',
            'ip',
            'port',
            'usuario',
            'senha',
            'ativo',
        ]);
    }

    private function encryptSecret(string $value): string
    {
        $plain = trim($value);
        if ($plain === '') {
            return '';
        }

        if (str_starts_with($plain, self::SECRET_PREFIX)) {
            $decoded = $this->decryptSecret($plain);
            if ($decoded !== '') {
                return $plain;
            }
        }

        return self::SECRET_PREFIX . base64_encode(Crypt::encryptString($plain));
    }

    private function decryptSecret(string $value): string
    {
        if ($value === '') {
            return '';
        }

        if (!str_starts_with($value, self::SECRET_PREFIX)) {
            return $value;
        }

        $payload = substr($value, strlen(self::SECRET_PREFIX));
        $cipher = base64_decode($payload, true);
        if ($cipher === false || $cipher === '') {
            return '';
        }

        try {
            $plain = Crypt::decryptString($cipher);
            return is_string($plain) ? $plain : '';
        } catch (\Throwable $e) {
            report($e);
            return '';
        }
    }

    public function readAtendentes(): array
    {
        return DB::table('atendentes')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
    }

    public function writeAtendentes(array $atendentes): void
    {
        $rows = [];
        foreach (array_values($atendentes) as $at) {
            if (!is_array($at)) {
                continue;
            }
            $rows[] = [
                'id' => (int) ($at['id'] ?? 0),
                'nome' => (string) ($at['nome'] ?? ''),
                'login' => (string) ($at['login'] ?? ''),
                'senha_hash' => (string) ($at['senha_hash'] ?? ''),
                'role' => (string) ($at['role'] ?? 'atendente'),
                'ativo' => (bool) ($at['ativo'] ?? true),
                'criado_em' => $at['criado_em'] ?? null,
            ];
        }
        $this->syncByPrimary('atendentes', 'id', $rows, [
            'nome',
            'login',
            'senha_hash',
            'role',
            'ativo',
            'criado_em',
        ]);
    }

    public function getSetting(string $key, ?string $default = null): ?string
    {
        if (!Schema::hasTable('app_settings')) {
            return $default;
        }
        $value = DB::table('app_settings')->where('key', $key)->value('value');
        return is_string($value) ? $value : $default;
    }

    public function setSetting(string $key, ?string $value): void
    {
        if (!Schema::hasTable('app_settings')) {
            return;
        }
        DB::table('app_settings')->updateOrInsert(
            ['key' => $key],
            ['value' => $value, 'updated_at' => now()]
        );
    }
}
