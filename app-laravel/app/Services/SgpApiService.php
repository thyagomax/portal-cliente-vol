<?php

namespace App\Services;

class SgpApiService
{
    public function __construct(
        private readonly string $apiUrl = '',
        private readonly string $token = '',
        private readonly string $app = 'appcliente',
        private readonly string $username = '',
        private readonly string $password = '',
    ) {
    }

    public static function fromConfig(): self
    {
        return new self(
            rtrim((string) config('services.sgp.url', ''), '/'),
            (string) config('services.sgp.token', ''),
            (string) config('services.sgp.app', 'appcliente'),
            (string) config('services.sgp.username', ''),
            (string) config('services.sgp.password', ''),
        );
    }

    public function isConfigured(): bool
    {
        return $this->apiUrl !== '' && $this->token !== '';
    }

    public function isAdminSearchConfigured(): bool
    {
        return $this->apiUrl !== '' && $this->username !== '' && $this->password !== '';
    }

    public function listarCpfsPorVencimentoAdmin(array $mapCodeToDay, int $maxPagesPerCode = 250): array
    {
        if (!$this->isAdminSearchConfigured() || app()->environment('testing')) {
            return [
                'ok' => false,
                'erro' => 'Busca admin SGP nao configurada (url/username/password).',
                'cpfs_por_dia' => [],
                'total_cpfs' => 0,
                'paginas_lidas' => 0,
                'erros' => 0,
            ];
        }

        $cookieFile = tempnam(sys_get_temp_dir(), 'sgp_admin_cookie_');
        if ($cookieFile === false) {
            return [
                'ok' => false,
                'erro' => 'Falha ao criar sessao temporaria.',
                'cpfs_por_dia' => [],
                'total_cpfs' => 0,
                'paginas_lidas' => 0,
                'erros' => 1,
            ];
        }

        $cpfsPorDia = [];
        $paginasLidas = 0;
        $erros = 0;

        try {
            $loginOk = $this->loginAdminSearch($cookieFile);
            if (!$loginOk['ok']) {
                return [
                    'ok' => false,
                    'erro' => (string) ($loginOk['erro'] ?? 'Falha no login admin SGP.'),
                    'cpfs_por_dia' => [],
                    'total_cpfs' => 0,
                    'paginas_lidas' => 0,
                    'erros' => 1,
                ];
            }

            foreach ($mapCodeToDay as $code => $day) {
                $codigo = (int) $code;
                $dia = (int) $day;
                if ($codigo <= 0 || $dia <= 0 || $dia > 31) {
                    continue;
                }

                $paginasVistas = [];
                for ($page = 1; $page <= max(1, $maxPagesPerCode); $page++) {
                    $url = $this->apiUrl
                        . '/admin/cliente/search/?tipoq=cliente'
                        . '&status=6&status=1&status=4'
                        . '&vencimento=' . urlencode((string) $codigo)
                        . '&page=' . urlencode((string) $page)
                        . '&botao_consulta=Consultar';

                    $resp = $this->httpRequest('GET', $url, [], $cookieFile, $url);
                    if (($resp['ok'] ?? false) !== true) {
                        $erros++;
                        break;
                    }

                    $html = (string) ($resp['body'] ?? '');
                    $paginasLidas++;

                    // Sessao expirada, tenta relogar uma vez por codigo.
                    if ($this->isLoginPage($html)) {
                        $retry = $this->loginAdminSearch($cookieFile);
                        if (!($retry['ok'] ?? false)) {
                            $erros++;
                            break;
                        }
                        $respRetry = $this->httpRequest('GET', $url, [], $cookieFile, $url);
                        if (($respRetry['ok'] ?? false) !== true) {
                            $erros++;
                            break;
                        }
                        $html = (string) ($respRetry['body'] ?? '');
                        $paginasLidas++;
                        if ($this->isLoginPage($html)) {
                            $erros++;
                            break;
                        }
                    }

                    $cpfsPagina = $this->extrairCpfsDoHtml($html);
                    sort($cpfsPagina);
                    $hashPagina = md5(implode('|', $cpfsPagina));
                    if (isset($paginasVistas[$hashPagina])) {
                        break;
                    }
                    $paginasVistas[$hashPagina] = true;

                    if (empty($cpfsPagina)) {
                        break;
                    }

                    foreach ($cpfsPagina as $cpf) {
                        $cpfNum = preg_replace('/\D+/', '', $cpf);
                        if ($cpfNum === '') {
                            continue;
                        }
                        if (!isset($cpfsPorDia[$dia])) {
                            $cpfsPorDia[$dia] = [];
                        }
                        $cpfsPorDia[$dia][$cpfNum] = true;
                    }

                    if (!$this->temIndicacaoProximaPagina($html, $page)) {
                        break;
                    }
                }
            }
        } finally {
            if (is_file($cookieFile)) {
                @unlink($cookieFile);
            }
        }

        $totalCpfs = 0;
        $out = [];
        foreach ($cpfsPorDia as $dia => $cpfsMap) {
            $lista = array_keys($cpfsMap);
            sort($lista);
            $out[(int) $dia] = $lista;
            $totalCpfs += count($lista);
        }

        return [
            'ok' => true,
            'erro' => null,
            'cpfs_por_dia' => $out,
            'total_cpfs' => $totalCpfs,
            'paginas_lidas' => $paginasLidas,
            'erros' => $erros,
        ];
    }

    public function buscarContratosCliente(string $cpfCnpj): array
    {
        if (!$this->isConfigured() || app()->environment('testing')) {
            return [];
        }

        $cpfCnpj = preg_replace('/\D+/', '', $cpfCnpj);
        $response = $this->postForm('/api/ura/consultacliente/', [
            'token' => $this->token,
            'app' => $this->app,
            'cpfcnpj' => $cpfCnpj,
        ]);

        if (!is_array($response) || !isset($response['contratos']) || !is_array($response['contratos'])) {
            return [];
        }

        return $response['contratos'];
    }

    public function listarFaturasAbertas(string $cpfCnpj): array
    {
        if (!$this->isConfigured() || app()->environment('testing')) {
            return [];
        }

        $cpfCnpj = preg_replace('/\D+/', '', $cpfCnpj);
        $response = $this->postForm('/api/ura/titulos', [
            'token' => $this->token,
            'app' => $this->app,
            'cpfcnpj' => $cpfCnpj,
        ]);

        if (!is_array($response) || !isset($response['titulos']) || !is_array($response['titulos'])) {
            return [];
        }

        return array_values(array_filter($response['titulos'], fn ($titulo) => ($titulo['status'] ?? '') === 'aberto'));
    }

    public function liberarSinal(string $cpfCnpj, string $senha, string|int $contratoId): array
    {
        if (!$this->isConfigured() || app()->environment('testing')) {
            return ['error' => 'SGP nao configurado'];
        }

        $cpfCnpj = preg_replace('/\D+/', '', $cpfCnpj);
        $data = [
            'token' => $this->token,
            'app' => $this->app,
            'cpfcnpj' => $cpfCnpj,
            'senha' => $senha,
            'contrato' => (string) $contratoId,
        ];

        $endpoints = [
            '/api/central/promessapagamento/',
            '/api/central/promessapagamento',
            '/central/promessapagamento/',
        ];

        $ultimoErro = null;
        foreach ($endpoints as $endpoint) {
            $response = $this->postMultipart($endpoint, $data);
            if (is_array($response) && (($response['liberado'] ?? false) === true)) {
                return $response;
            }
            if (is_array($response) && !empty($response)) {
                $ultimoErro = $response;
            }
        }

        return is_array($ultimoErro) ? $ultimoErro : ['error' => 'Falha na comunicacao com a API do SGP'];
    }

    public function alterarSenhaCentral(string $cpfCnpj, string $senhaAtual, string $novaSenha): array
    {
        if (!$this->isConfigured() || app()->environment('testing')) {
            return ['sucesso' => false, 'mensagem' => 'SGP nao configurado.'];
        }

        $cpfCnpj = preg_replace('/\D+/', '', $cpfCnpj);
        $cookieFile = tempnam(sys_get_temp_dir(), 'sgp_cookie_');
        if ($cookieFile === false) {
            return ['sucesso' => false, 'mensagem' => 'Falha ao criar sessao temporaria.'];
        }

        try {
            $loginUrl = $this->apiUrl . '/accounts/central/login/';
            $alterarUrl = $this->apiUrl . '/central/alterarsenha/';

            $ch = curl_init();
            curl_setopt_array($ch, [
                CURLOPT_URL => $loginUrl,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_COOKIEJAR => $cookieFile,
                CURLOPT_COOKIEFILE => $cookieFile,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_TIMEOUT => 30,
            ]);
            $loginPage = curl_exec($ch);
            curl_close($ch);

            if (!is_string($loginPage) || $loginPage === '') {
                return ['sucesso' => false, 'mensagem' => 'Erro ao conectar com o SGP.'];
            }

            if (!preg_match("/csrfmiddlewaretoken[^>]+value='([^']+)'/", $loginPage, $matchesLogin)
                && !preg_match('/name="csrfmiddlewaretoken" value="([^"]+)"/', $loginPage, $matchesLogin)) {
                return ['sucesso' => false, 'mensagem' => 'Erro ao obter token de seguranca.'];
            }
            $csrfLogin = $matchesLogin[1];

            $ch = curl_init();
            curl_setopt_array($ch, [
                CURLOPT_URL => $loginUrl,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => http_build_query([
                    'csrfmiddlewaretoken' => $csrfLogin,
                    'metodo' => 'cpfcnpj',
                    'cpfcnpj' => $cpfCnpj,
                ]),
                CURLOPT_COOKIEJAR => $cookieFile,
                CURLOPT_COOKIEFILE => $cookieFile,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_TIMEOUT => 30,
                CURLOPT_HTTPHEADER => [
                    'Referer: ' . $loginUrl,
                ],
            ]);
            curl_exec($ch);
            $loginHttp = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($loginHttp !== 302) {
                return ['sucesso' => false, 'mensagem' => 'Falha ao autenticar no SGP. Verifique seu CPF.'];
            }

            $ch = curl_init();
            curl_setopt_array($ch, [
                CURLOPT_URL => $alterarUrl,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_COOKIEJAR => $cookieFile,
                CURLOPT_COOKIEFILE => $cookieFile,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_TIMEOUT => 30,
            ]);
            $alterarPage = curl_exec($ch);
            curl_close($ch);

            if (!is_string($alterarPage) || $alterarPage === '') {
                return ['sucesso' => false, 'mensagem' => 'Erro ao carregar formulario de senha.'];
            }

            if (!preg_match("/csrfmiddlewaretoken[^>]+value='([^']+)'/", $alterarPage, $matchesChange)
                && !preg_match('/name="csrfmiddlewaretoken" value="([^"]+)"/', $alterarPage, $matchesChange)) {
                return ['sucesso' => false, 'mensagem' => 'Erro ao obter token do formulario.'];
            }
            $csrfChange = $matchesChange[1];

            $ch = curl_init();
            curl_setopt_array($ch, [
                CURLOPT_URL => $alterarUrl,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => http_build_query([
                    'csrfmiddlewaretoken' => $csrfChange,
                    'central_password_old' => $senhaAtual,
                    'central_password_new_1' => $novaSenha,
                    'central_password_new_2' => $novaSenha,
                ]),
                CURLOPT_COOKIEJAR => $cookieFile,
                CURLOPT_COOKIEFILE => $cookieFile,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_TIMEOUT => 30,
                CURLOPT_HEADER => true,
                CURLOPT_HTTPHEADER => [
                    'Referer: ' . $alterarUrl,
                ],
            ]);
            $response = curl_exec($ch);
            $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            $responseText = is_string($response) ? $response : '';
            if ($httpCode === 302 && stripos($responseText, 'alterada com sucesso') !== false) {
                return ['sucesso' => true, 'mensagem' => 'Senha alterada com sucesso!'];
            }

            if ($httpCode === 200) {
                if (preg_match('/<p[^>]*>(.*?)<\/p>/is', $responseText, $errMatch)) {
                    $errMsg = trim(strip_tags($errMatch[1]));
                    if (stripos($errMsg, 'senha atual') !== false) {
                        return ['sucesso' => false, 'mensagem' => 'A senha atual informada esta incorreta.'];
                    }
                    if ($errMsg !== '') {
                        return ['sucesso' => false, 'mensagem' => $errMsg];
                    }
                }
                return ['sucesso' => false, 'mensagem' => 'Erro ao alterar senha. Verifique os dados informados.'];
            }

            return ['sucesso' => false, 'mensagem' => 'Resposta inesperada do SGP (HTTP ' . $httpCode . ').'];
        } finally {
            if (file_exists($cookieFile)) {
                @unlink($cookieFile);
            }
        }
    }

    private function postForm(string $endpoint, array $data): ?array
    {
        if ($this->apiUrl === '') {
            return null;
        }

        $url = $this->apiUrl . $endpoint;
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/x-www-form-urlencoded',
            'Accept: application/json',
            'User-Agent: PortalClienteLaravel/1.0',
        ]);

        $response = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error !== '') {
            return ['error' => 'CURL: ' . $error, 'http_code' => $httpCode];
        }

        $decoded = json_decode((string) $response, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            $decoded['http_code'] = $decoded['http_code'] ?? $httpCode;
            return $decoded;
        }

        return [
            'error' => 'HTTP ' . $httpCode,
            'http_code' => $httpCode,
            'raw_response' => mb_substr((string) $response, 0, 400),
        ];
    }

    private function postMultipart(string $endpoint, array $data): ?array
    {
        if ($this->apiUrl === '') {
            return null;
        }

        $url = $this->apiUrl . $endpoint;
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $data);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Accept: application/json',
            'User-Agent: PortalClienteLaravel/1.0',
        ]);

        $response = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error !== '') {
            return ['error' => 'CURL: ' . $error, 'http_code' => $httpCode];
        }

        $decoded = json_decode((string) $response, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            $decoded['http_code'] = $decoded['http_code'] ?? $httpCode;
            return $decoded;
        }

        return [
            'error' => 'HTTP ' . $httpCode,
            'http_code' => $httpCode,
            'raw_response' => mb_substr((string) $response, 0, 400),
        ];
    }

    private function loginAdminSearch(string $cookieFile): array
    {
        $loginUrl = $this->apiUrl . '/accounts/login/';
        $respGet = $this->httpRequest('GET', $loginUrl, [], $cookieFile, $loginUrl);
        if (($respGet['ok'] ?? false) !== true) {
            return ['ok' => false, 'erro' => 'Falha ao abrir login admin do SGP.'];
        }

        $html = (string) ($respGet['body'] ?? '');
        $csrf = $this->extrairCsrfToken($html);
        if ($csrf === '') {
            return ['ok' => false, 'erro' => 'Falha ao obter CSRF do login admin SGP.'];
        }

        $form = [
            'csrfmiddlewaretoken' => $csrf,
            'username' => $this->username,
            'password' => $this->password,
            'next' => '/admin/cliente/search/',
        ];

        $respPost = $this->httpRequest('POST', $loginUrl, $form, $cookieFile, $loginUrl);
        if (($respPost['ok'] ?? false) !== true) {
            return ['ok' => false, 'erro' => 'Falha no envio de credenciais admin SGP.'];
        }

        $checkUrl = $this->apiUrl . '/admin/cliente/search/?tipoq=cliente';
        $respCheck = $this->httpRequest('GET', $checkUrl, [], $cookieFile, $checkUrl);
        if (($respCheck['ok'] ?? false) !== true) {
            return ['ok' => false, 'erro' => 'Falha ao validar sessao admin SGP.'];
        }

        $checkBody = (string) ($respCheck['body'] ?? '');
        if ($this->isLoginPage($checkBody)) {
            return ['ok' => false, 'erro' => 'Credenciais admin SGP invalidas ou sem permissao.'];
        }

        return ['ok' => true];
    }

    private function httpRequest(string $method, string $url, array $data, string $cookieFile, string $referer): array
    {
        $ch = curl_init();
        $headers = [
            'User-Agent: PortalClienteLaravel/1.0',
        ];

        if (strtoupper($method) === 'POST') {
            $headers[] = 'Content-Type: application/x-www-form-urlencoded';
        }

        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 45);
        curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieFile);
        curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_REFERER, $referer);

        if (strtoupper($method) === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
        }

        $body = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error !== '') {
            return ['ok' => false, 'http_code' => $httpCode, 'erro' => $error];
        }

        if ($httpCode >= 400 || !is_string($body)) {
            return ['ok' => false, 'http_code' => $httpCode, 'erro' => 'HTTP ' . $httpCode, 'body' => (string) $body];
        }

        return ['ok' => true, 'http_code' => $httpCode, 'body' => $body];
    }

    private function extrairCsrfToken(string $html): string
    {
        if (preg_match('/name=[\'"]csrfmiddlewaretoken[\'"]\s+value=[\'"]([^\'"]+)[\'"]/i', $html, $m)) {
            return trim((string) $m[1]);
        }
        if (preg_match('/value=[\'"]([^\'"]+)[\'"]\s+name=[\'"]csrfmiddlewaretoken[\'"]/i', $html, $m)) {
            return trim((string) $m[1]);
        }
        return '';
    }

    private function isLoginPage(string $html): bool
    {
        $h = strtolower($html);
        return str_contains($h, 'name="password"') && (str_contains($h, 'name="username"') || str_contains($h, 'name="login"'));
    }

    private function extrairCpfsDoHtml(string $html): array
    {
        $matches = [];
        preg_match_all('/\b\d{3}\.?\d{3}\.?\d{3}-?\d{2}\b/u', $html, $matches);
        $cpfs = array_values(array_unique($matches[0] ?? []));
        return array_values(array_filter($cpfs, function ($cpf) {
            $n = preg_replace('/\D+/', '', (string) $cpf);
            return strlen($n) === 11;
        }));
    }

    private function temIndicacaoProximaPagina(string $html, int $pageAtual): bool
    {
        $next = $pageAtual + 1;
        $patterns = [
            '/[?&]page=' . preg_quote((string) $next, '/') . '(?:[&"\'])/i',
            '/>\s*Proxima\s*</i',
            '/rel=["\']next["\']/i',
            '/aria-label=["\']Next["\']/i',
        ];

        foreach ($patterns as $p) {
            if (preg_match($p, $html)) {
                return true;
            }
        }

        return false;
    }
}
