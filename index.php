<?php

interface HttpClientInterface {
    public function post(string $url, array $headers, array $data): array;
    public function get(string $url, array $headers): array;
}

class CurlHttpCliente implements HttpClientInterface {

    public function post(string $url, array $headers, array $data): array
    {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        if (curl_errno($ch)) {
            throw new Exception('Erro no curl: ' . curl_error($ch));
        }

        curl_close($ch);

        if ($httpCode < 200 || $httpCode >= 300) {
            throw new Exception("Erro HTTP: código $httpCode - resposta: $response");
        }

        return json_decode($response, true) ?? [];
    }

    public function get(string $url, array $headers): array
    {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        if (curl_errno($ch)) {
            throw new Exception('Erro no curl: ' . curl_error($ch));
        }

        curl_close($ch);

        if ($httpCode < 200 || $httpCode >= 300) {
            throw new Exception("Erro HTTP: código $httpCode - resposta: $response");
        }

        return json_decode($response, true) ?? [];
    }
}


// ----------------------
// Classe Language
// ----------------------

class Language {
    private string $code;
    private string $name;

    public function __construct(string $code, string $name){
        $this->code = $code;
        $this->name = $name;
    }

    public function getCode(): string{
        return $this->code;
    }

    public function getName(): string{
        return $this->name;
    }

    public function toArray(): array{
        return [
            'codigo' => $this->code,
            'nome' => $this->name
        ];
    }
}


// ----------------------
// Classe Translation
// ----------------------

class Translation {
    private string $originalText;
    private string $translatedText;
    private Language $sourceLanguage;
    private Language $targetLanguage;
    private \DateTime $timestamp;

    public function __construct(string $originalText, string $translatedText, Language $sourceLanguage, Language $targetLanguage){
        $this->originalText = $originalText;
        $this->translatedText = $translatedText;
        $this->sourceLanguage = $sourceLanguage;
        $this->targetLanguage = $targetLanguage;
        $this->timestamp = new \DateTime();
    }

    public function getOriginalText(): string{
        return $this->originalText;
    }

    public function getTranslatedText(): string{
        return $this->translatedText;
    }

    public function getSourceLanguage(): Language{
        return $this->sourceLanguage;
    }

    public function getTargetLanguage(): Language{
        return $this->targetLanguage;
    }

    public function getTimestamp(): \DateTime{
        return $this->timestamp;
    }

    public function toArray(): array{
        return [
            'texto_original'=> $this->originalText,
            'texto_traduzido'=> $this->translatedText,
            'idioma_origem'=> $this->sourceLanguage->toArray(),
            'idioma_destino'=> $this->targetLanguage->toArray(),
            'data_hora'=> $this->timestamp->format('d/m/Y H:i:s'),
        ];
    }
}


// ----------------------
// Repositório de idiomas
// ----------------------

class LanguageRepository {

    private array $languages = [
        'pt' => 'Português',
        'en' => 'Inglês',
        'es' => 'Espanhol',
        'fr' => 'Francês',
        'de' => 'Alemão',
        'it' => 'Italiano',
        'ja' => 'Japonês',
        'ko' => 'Coreano',
        'zh' => 'Chinês',
        'ru' => 'Russo',
        'ar' => 'Árabe',
        'hi' => 'Hindi'
    ];

    public function getLanguage(string $code): Language {
        if (!isset($this->languages[$code])){
            throw new Exception("Idioma não suportado: $code");
        }

        return new Language($code, $this->languages[$code]);
    }

    public function getAllLanguages(): array {
        $result = [];
        foreach ($this->languages as $code => $name) {
            $result[] = new Language($code, $name);
        }
        return $result;
    }
}


// ----------------------
// Serviço de tradução
// ----------------------

class TranslationService {
    private const BASE_URL = 'https://google-translate113.p.rapidapi.com/api/v1/translator/text';

    private string $apiKey;
    private HttpClientInterface $httpClient;
    private LanguageRepository $languageRepository;

    public function __construct(string $apiKey, HttpClientInterface $httpClient, LanguageRepository $languageRepository)
    {
        $this->apiKey = $apiKey;
        $this->httpClient = $httpClient;
        $this->languageRepository = $languageRepository;
    }

    public function translate(string $text, string $targetLang, string $sourceLang = 'auto'): Translation {

        $headers = [
            "Content-Type: application/json",
            "x-rapidapi-host: google-translate113.p.rapidapi.com",
            "x-rapidapi-key: " . $this->apiKey
        ];

        $data = [
            "from"=> $sourceLang,
            "to"=> $targetLang,
            "text"=> $text
        ];

        try {
            $response = $this->httpClient->post(self::BASE_URL, $headers, $data);

            if (!isset($response['trans'])) {
                throw new Exception('Resposta inválida da API: ' . json_encode($response));
            }

            $translatedText = $response['trans'];

            $sourceLanguageObj = $this->languageRepository->getLanguage($sourceLang === 'auto' ? 'en' : $sourceLang);
            $targetLanguageObj = $this->languageRepository->getLanguage($targetLang);

            return new Translation($text, $translatedText, $sourceLanguageObj, $targetLanguageObj);

        } catch (Exception $e) {
            throw new Exception("Erro ao traduzir: " . $e->getMessage());
        }
    }

    public function translateBatch(array $texts, string $targetLang, string $sourceLang = 'auto'): array {
        $translations = [];

        foreach ($texts as $text) {
            $translations[] = $this->translate($text, $targetLang, $sourceLang);
        }

        return $translations;
    }
}

class OutputFormatter {

    public array $translations;

    public function __construct(array $translations)
    {
        $this->translations = $translations;
    }

    public function format( array $translations){
        echo "O texto a ser traduzido é: $translations[0]<br>";
        echo "O texto traduzido é: $translations[1]<br>";
        echo "O texto nativo é: $translations[2]<br>";
    }

    
    

}

$httpClient = new CurlHttpCliente();
$langRepo = new LanguageRepository();

$transServ = new TranslationService(
    '2c4db872a5msha6004aac23839d0p1f9599jsne559eccfd11c',
    $httpClient,
    $langRepo
);

$text1 = "Esse texto será traduzido de forma muito porca provavelmente";

$translation = $transServ->translate($text1, 'en', 'pt');

echo "<pre>";
print_r($translation->toArray());
echo "</pre>";





