<?php

namespace App\Http\Controllers\Ia;

use App\Http\Controllers\Controller;
use App\Models\IaConectorToken;
use App\Models\IaUso;
use App\Services\Ia\ConectorFerramentas;
use App\Services\Ia\IaService;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Throwable;

/**
 * Conector MCP (Model Context Protocol, HTTP): permite usar o sistema de dentro do Claude
 * (Configurações → Conectores → "Adicionar conector personalizado") ou de outra IA compatível com MCP.
 * Cada pessoa usa a própria chave (Inteligência artificial → Conectar ao Claude): age em nome dela,
 * com os mesmos limites do perfil dela.
 */
class McpController extends Controller
{
    private const VERSOES = ['2025-06-18', '2025-03-26', '2024-11-05'];

    public function __construct(private ConectorFerramentas $ferramentas, private IaService $ia)
    {
    }

    public function get()
    {
        return response()->json(['erro' => 'Use POST (MCP por HTTP).'], 405, ['Allow' => 'POST']);
    }

    public function post(Request $request, ?string $chave = null)
    {
        $config = $this->ia->config();
        $chave ??= $request->bearerToken();
        $token = IaConectorToken::acharValida($chave);
        $user = $token?->user;

        if (!$config->conector_ativo) {
            return $this->erroHttp(403, 'O conector da ASPRA está desligado. A Presidência liga em Administração → Inteligência artificial.');
        }
        if (!$token || !$user || !$user->hasAnyRole($config->perfis ?? [])) {
            return $this->erroHttp(401, 'Chave do conector inválida, vencida ou revogada. Gere outra em Inteligência artificial → Conectar ao Claude.');
        }

        $msg = $request->json()->all();
        $lote = array_is_list($msg) && $msg !== [];
        $respostas = [];
        foreach ($lote ? $msg : [$msg] as $m) {
            $r = $this->tratar($m, $user, $token);
            if ($r !== null) {
                $respostas[] = $r;
            }
        }
        $token->forceFill(['ultimo_uso_em' => now()])->save();

        if ($respostas === []) {
            return response('', 202);
        }

        return response()->json($lote ? $respostas : $respostas[0]);
    }

    private function tratar(mixed $m, $user, IaConectorToken $token): ?array
    {
        if (!is_array($m) || ($m['jsonrpc'] ?? null) !== '2.0' || !isset($m['method'])) {
            return $this->erro($m['id'] ?? null, -32600, 'Pedido inválido');
        }
        $id = $m['id'] ?? null;
        $metodo = (string) $m['method'];
        if (!array_key_exists('id', $m)) {
            return null; // notificação (ex.: notifications/initialized)
        }

        return match ($metodo) {
            'initialize' => $this->ok($id, [
                'protocolVersion' => in_array($m['params']['protocolVersion'] ?? '', self::VERSOES, true) ? $m['params']['protocolVersion'] : self::VERSOES[0],
                'capabilities' => ['tools' => ['listChanged' => false]],
                'serverInfo' => ['name' => 'aspra-pmrn', 'title' => 'Sistema da ASPRA PM/RN', 'version' => '1.0'],
                'instructions' => 'Sistema da ASPRA PM/RN (associação de policiais e bombeiros militares do RN). Responda em português do Brasil. '
                    . 'Você age em nome de ' . $user->name . ' e só vê o que o perfil dessa pessoa permite. O conector lê e cria rascunhos; '
                    . 'assinar, enviar, tramitar e decidir é sempre feito pela pessoa no sistema. Não invente dados: se a ferramenta não trouxe, diga que não está no sistema.',
            ]),
            'ping' => $this->ok($id, (object) []),
            'tools/list' => $this->ok($id, ['tools' => $this->ferramentas->definicoes()]),
            'tools/call' => $this->chamar($id, $m['params'] ?? [], $user),
            'resources/list' => $this->ok($id, ['resources' => []]),
            'prompts/list' => $this->ok($id, ['prompts' => []]),
            default => $this->erro($id, -32601, "Método não suportado: {$metodo}"),
        };
    }

    private function chamar($id, array $params, $user): array
    {
        $nome = (string) ($params['name'] ?? '');
        $args = is_array($params['arguments'] ?? null) ? $params['arguments'] : [];
        $uso = ['user_id' => $user->id, 'funcao' => Str::limit('conector:' . $nome, 30, ''), 'provedor' => 'conector', 'modelo' => 'mcp', 'created_at' => now()];

        Auth::setUser($user); // escopos (regional) e auditoria valem para a pessoa dona da chave
        try {
            $resultado = $this->ferramentas->executar($user, $nome, $args);
            IaUso::create($uso);
            $json = json_encode($resultado, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

            return $this->ok($id, ['content' => [['type' => 'text', 'text' => $json]], 'isError' => false]);
        } catch (DomainException $e) {
            IaUso::create($uso + ['sucesso' => false, 'erro' => Str::limit($e->getMessage(), 290)]);

            return $this->ok($id, ['content' => [['type' => 'text', 'text' => $e->getMessage()]], 'isError' => true]);
        } catch (Throwable $e) {
            report($e);
            IaUso::create($uso + ['sucesso' => false, 'erro' => 'erro interno']);

            return $this->ok($id, ['content' => [['type' => 'text', 'text' => 'Erro interno no sistema da ASPRA. Tente de novo ou avise a equipe de TI.']], 'isError' => true]);
        }
    }

    private function ok($id, $resultado): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'result' => $resultado];
    }

    private function erro($id, int $codigo, string $mensagem): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $codigo, 'message' => $mensagem]];
    }

    private function erroHttp(int $status, string $mensagem)
    {
        return response()->json(['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => -32001, 'message' => $mensagem]], $status);
    }
}
