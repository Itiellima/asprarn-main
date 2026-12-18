<?php

namespace App\Livewire;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Livewire\Component;

/**
 * Últimos posts do Instagram na página inicial.
 * A resposta da API fica em cache: a página não chama o Instagram a cada visita
 * e continua de pé se a API estiver lenta, fora do ar ou com o token vencido.
 */
class InstagramPost extends Component
{
    public const CHAVE_CACHE = 'instagram.midias';

    public const PERFIL = 'https://www.instagram.com/associacaosdospracas/';

    /** Busca na API; null quando falha (para não guardar a falha por 1 hora) */
    private function buscarNaApi(): ?array
    {
        $token = config('services.instagram.token');
        $userId = config('services.instagram.user_id');

        if (!$token || !$userId) {
            return [];
        }

        try {
            $response = Http::timeout(5)->get("https://graph.instagram.com/{$userId}/media", [
                'fields' => 'id,caption,media_type,media_url,thumbnail_url,permalink',
                'access_token' => $token,
            ]);

            if ($response->successful()) {
                return $response->json('data') ?? [];
            }

            logger()->error('Instagram API Request Failed', ['status' => $response->status(), 'body' => $response->body()]);
        } catch (\Exception $e) {
            logger()->error('Error fetching Instagram media: ' . $e->getMessage());
        }

        return null;
    }

    private function midias(): array
    {
        $emCache = Cache::get(self::CHAVE_CACHE);

        if ($emCache !== null) {
            return $emCache;
        }

        $midias = $this->buscarNaApi();

        // Sucesso fica 1 hora; falha fica só 5 minutos (tenta de novo logo, sem martelar a API)
        Cache::put(self::CHAVE_CACHE, $midias ?? [], $midias === null ? now()->addMinutes(5) : now()->addHour());

        return $midias ?? [];
    }

    /**
     * Deixa cada post com campos garantidos para a view. A API nem sempre manda tudo:
     * vídeo com música protegida vem sem media_url (só a capa em thumbnail_url).
     * Post sem nada que dê para mostrar fica de fora, em vez de derrubar a página.
     *
     * @return array<int, array{video: ?string, imagem: ?string, link: string, legenda: string}>
     */
    public static function normalizar(array $midias): array
    {
        $posts = [];

        foreach ($midias as $midia) {
            if (!is_array($midia)) {
                continue;
            }

            $ehVideo = ($midia['media_type'] ?? null) === 'VIDEO';
            $video = $ehVideo ? ($midia['media_url'] ?? null) : null;
            // Em vídeo, media_url é o próprio vídeo (não serve de imagem): usa a capa
            $imagem = $ehVideo ? ($midia['thumbnail_url'] ?? null) : ($midia['media_url'] ?? $midia['thumbnail_url'] ?? null);

            if (!$video && !$imagem) {
                continue;
            }

            $posts[] = [
                'video' => $video,
                'imagem' => $imagem,
                'link' => $midia['permalink'] ?? self::PERFIL,
                'legenda' => $midia['caption'] ?? 'Post do Instagram',
            ];
        }

        return $posts;
    }

    public function render()
    {
        // Passado direto para a view (e não como propriedade pública), para a lista
        // não ir embutida no HTML como estado do Livewire.
        // Normaliza depois do cache: vale também para o que já estava guardado.
        return view('livewire.instagram-post', ['instagram' => self::normalizar($this->midias())]);
    }
}
