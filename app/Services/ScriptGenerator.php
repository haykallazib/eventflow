<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Script;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Membuat naskah (sambutan, MC, doa). Bila OPENROUTER_API_KEY kosong,
 * dipakai templat bawaan agar aplikasi tetap dapat dicoba tanpa layanan AI.
 */
class ScriptGenerator
{
    private const DEFAULT_PRIMARY_MODEL = 'nvidia/nemotron-3.5-super-vl:free';

    private const DEFAULT_SECONDARY_MODEL = 'liquid/lfm-3-1.7b:free';

    public function usesAi(): bool
    {
        return filled(config('services.openrouter.key'));
    }

    public function generate(Event $event, string $type): string
    {
        abort_unless(array_key_exists($type, Script::TYPES), 404);

        if ($type === 'doa') {
            $content = $this->prayerTemplate($event);
        } elseif ($this->usesAi()) {
            set_time_limit(0);
            $content = $this->callAi($event, $type);
        } else {
            $content = $this->template($event, $type);
        }

        return Script::cleanDraftContent($content);
    }

    /**
     * @return array<int, string>
     */
    private function modelsToTry(): array
    {
        $configuredPrimary = config('services.openrouter.model');
        $configuredFallback = config('services.openrouter.fallback_model');

        $candidates = [
            filled($configuredPrimary) ? trim((string) $configuredPrimary) : self::DEFAULT_PRIMARY_MODEL,
            filled($configuredFallback) ? trim((string) $configuredFallback) : self::DEFAULT_SECONDARY_MODEL,
            self::DEFAULT_PRIMARY_MODEL,
            self::DEFAULT_SECONDARY_MODEL,
        ];

        $unique = [];
        foreach ($candidates as $model) {
            if ($model !== '' && ! in_array($model, $unique, true)) {
                $unique[] = $model;
            }
        }

        return $unique;
    }

    private function callAi(Event $event, string $type): string
    {
        $models = $this->modelsToTry();
        if ($models === []) {
            throw new RuntimeException('Model OpenRouter belum diatur.');
        }

        $apiKey = trim((string) config('services.openrouter.key'));
        $url = config('services.openrouter.url');
        $prompt = $this->prompt($event, $type);
        $maxTokens = 6000;

        $lastException = null;
        $totalModels = count($models);

        foreach ($models as $index => $model) {
            $response = Http::timeout(0)
                ->connectTimeout(0)
                ->withHeaders([
                    'Authorization' => 'Bearer '.$apiKey,
                ])
                ->post($url, [
                    'model' => $model,
                    'max_tokens' => $maxTokens,
                    'messages' => [
                        [
                            'role' => 'system',
                            'content' => 'Anda penulis naskah acara berbahasa Indonesia yang jelas dan sopan. '
                                .'Ikuti gaya yang diminta untuk setiap bagian dan tulis hanya naskah, tanpa pengantar atau penutup di luar naskah.',
                        ],
                        ['role' => 'user', 'content' => $prompt],
                    ],
                ]);

            if ($response->failed()) {
                $lastException = $this->buildHttpException($response, $model);
                $status = $response->status();

                // Coba model berikutnya jika rate limit / provider error (429) atau model tidak tersedia (404)
                $hasNextModel = $index < ($totalModels - 1);
                if ($hasNextModel && in_array($status, [404, 408, 429, 500, 502, 503, 504], true)) {
                    usleep(500000);
                    continue;
                }

                throw $lastException;
            }

            $text = trim((string) data_get($response->json(), 'choices.0.message.content', ''));
            if ($text === '') {
                $lastException = new RuntimeException("Layanan AI ({$model}) mengembalikan naskah kosong.");
                if ($index < ($totalModels - 1)) {
                    usleep(500000);
                    continue;
                }
                throw $lastException;
            }

            return $text;
        }

        throw $lastException ?? new RuntimeException('Layanan AI gagal memproses permintaan.');
    }

    private function buildHttpException(Response $response, string $model): RuntimeException
    {
        $providerMessage = data_get($response->json(), 'error.message');
        if (is_string($providerMessage)) {
            $providerMessage = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $providerMessage) ?? '';
            $providerMessage = preg_replace('/(?:sk-or-v1-|Bearer\s+)[A-Za-z0-9._~+\/=-]+/i', '[redacted]', $providerMessage) ?? '';
            $providerMessage = mb_substr(trim($providerMessage), 0, 240);
        }

        $detail = filled($providerMessage) ? ' Pesan OpenRouter: '.$providerMessage : '';

        return new RuntimeException("Layanan AI tidak merespons ({$response->status()}) pada model {$model}.".$detail);
    }

    private function context(Event $event): string
    {
        $lines = [
            'Nama acara: '.$event->name,
            'Tema: '.($event->theme ?: '-'),
            'Tanggal: '.$event->event_date->translatedFormat('d F Y'),
            'Waktu: '.$event->start_time.' - '.$event->endTime().' WIB',
            'Lokasi: '.($event->location ?: '-'),
        ];
        foreach ($event->speakers as $s) {
            $lines[] = ucfirst($s->kind).': '.$s->name.($s->role ? " ({$s->role})" : '').($s->topic ? ", topik {$s->topic}" : '');
        }

        return implode("\n", $lines);
    }

    private function prompt(Event $event, string $type): string
    {
        $ask = match ($type) {
            'sambutan' => $this->sambutanPrompt($event),
            'mc' => "Tulis naskah MC lengkap berurutan mengikuti rundown berikut:\n".$event->sessions
                ->map(fn ($s) => "{$s->start_time}-{$s->endTime()} {$s->title} (PIC: {$s->pic})")->implode("\n"),
        };

        return $ask."\n\nData acara:\n".$this->context($event);
    }

    private function sambutanPrompt(Event $event): string
    {
        $sessions = $this->welcomeSessions($event);
        $schedule = collect($sessions)->map(fn (array $session, int $index) => sprintf(
            '%d. %s | PIC: %s | Waktu: %s-%s',
            $index + 1,
            $session['title'],
            $session['pic'],
            $session['start_time'],
            $session['end_time'],
        ))->implode("\n");

        return 'Tulis tepat '.count($sessions).' naskah sambutan, satu untuk setiap sesi sambutan pada rundown di bawah. '
            .'Untuk setiap sambutan, buat dua pilihan berlabel persis "VERSI FORMAL" dan "VERSI NONFORMAL", masing-masing 2-3 paragraf. '
            .'Cantumkan judul "SAMBUTAN [nomor] — [nama sesi/PIC]" sebelum dua versinya. '
            .'Sesuaikan isi dan penyebutan pembicara dengan PIC sesi masing-masing, serta ikuti urutan rundown. '
            .'Versi formal harus resmi dan khidmat. Versi nonformal harus hangat, akrab, ringan, dan tidak kaku agar suasana acara tidak tegang; tetap sopan dan pantas, gunakan bahasa percakapan yang wajar, hindari slang berlebihan. '
            ."Jangan menambah sambutan di luar jumlah sesi atau mengarang fakta.\n\nRundown sambutan:\n".$schedule;
    }

    /**
     * @return array<int, array{title:string,pic:string,start_time:string,end_time:string}>
     */
    private function welcomeSessions(Event $event): array
    {
        $sessions = $event->sessions->where('type', 'sambutan')->values();

        if ($sessions->isEmpty()) {
            return [[
                'title' => 'Sambutan Ketua Panitia',
                'pic' => 'Ketua Panitia',
                'start_time' => '-',
                'end_time' => '-',
            ]];
        }

        return $sessions->map(fn ($session) => [
            'title' => $session->title,
            'pic' => $session->pic ?: 'Pembicara sambutan',
            'start_time' => $session->start_time,
            'end_time' => $session->endTime(),
        ])->all();
    }

    private function template(Event $event, string $type): string
    {
        $date = $event->event_date->translatedFormat('d F Y');
        $theme = $event->theme ?: $event->name;

        return match ($type) {
            'sambutan' => $this->sambutanTemplate($event, $date, $theme),
            'mc' => $this->mcTemplate($event),
        };
    }

    private function prayerTemplate(Event $event): string
    {
        $eventName = $event->name;
        $sections = [
            'arabic' => 'اَلسَّلَامُ عَلَيْكُمْ وَرَحْمَةُ اللَّهِ وَبَرَكَاتُهُ، بِسْمِ اللَّهِ الرَّحْمٰنِ الرَّحِيمِ، اَلْحَمْدُ لِلّٰهِ رَبِّ الْعَالَمِينَ، الَّذِي جَمَعَنَا فِي هٰذَا الْمَجْلِسِ الْمُبَارَكِ عَلَى طَاعَتِهِ وَمَحَبَّتِهِ، وَالصَّلَاةُ وَالسَّلَاامُ عَلَى أَشْرَفِ الْأَنْبِيَاءِ وَالْمُرْسَلِينَ، سَيِّدِنَا مُحَمَّدٍ وَعَلَى آلِهِ وَصَحْبِهِ أَجْمَعِينَ، رَبِّ اشْرَحْ لِي صَدْرِي، وَيَسِّرْ لِي أَمْرِي، وَاحْلُلْ عُقْدَةً مِنْ لِسَانِي، يَفْقَهُوا قَوْلِي، رَبَّنَا آتِنَا مِنْ لَدُنْكَ رَحْمَةً وَهَيِّئْ لَنَا مِنْ أَمْرِنَا رَشَدًا، رَبِّ زِدْنِي عِلْمًا وَارْزُقْنِي فَهْمًا، اللَّهُمَّ انْفَعْنَا بِمَا عَلَّمْتَنَا، وَعَلِّمْنَا مَا يَنْفَعُنَا، وَزِدْنَا عِلْمًا، اللَّهُمَّ بَارِكْ لَنَا فِي هٰذَا الْمَجْلِسِ، وَاجْعَلْهُ مَجْلِسَ خَيْرٍ وَبَرَكَةٍ وَرَحْمَةٍ، وَاجْعَلْ قُلُوبَنَا مُتَآلِفَةً وَنِيَّاتِنَا خَالِصَةً لِوَجْهِكَ الْكَرِيمِ، رَبَّنَا آتِنَا فِي الدُّنْيَا حَسَنَةً وَفِي الْآخِرَةِ حَسَنَةً وَقِنَا عَذَابَ النَّارِ، وَالْحَمْدُ لِلّٰهِ رَبِّ الْعَالَمِينَ.',
            'latin' => "Assalāmu'alaikum wa rahmatullāhi wa barakātuh. Bismillāhir-rahmānir-rahīm. Alhamdulillāhi rabbil-'ālamīn, alladzī jama'anā fī hādzal-majlisil-mubārak 'alā thā'atihi wa mahabbatih, wash-shalātu was-salāmu 'alā asyrafil-anbiyā'i wal-mursalīn, sayyidinā Muhammadin wa 'alā ālihi wa shahbihi ajma'īn. Rabbisyrah lī shadrī, wa yassir lī amrī, wahlul 'uqdatan min lisānī, yafqahū qaulī. Rabbanā ātinā min ladunka rahmatan wa hayyi' lanā min amrinā rasyadā. Rabbi zidnī 'ilmā warzuqnī fahmā. Allāhummanfa'nā bimā 'allamtanā, wa 'allimnā mā yanfa'unā, wa zidnā 'ilmā. Allāhumma bārik lanā fī hādzal-majlis, waj'alhu majlisa khairin wa barakatin wa rahmah, waj'al qulūbanā muta'ālifatan wa niyyātinā khālishatan liwajhikal-karīm. Rabbanā ātinā fid-dunyā hasanah wa fil-ākhirati hasanah wa qinā 'adzāban-nār. Walhamdulillāhi rabbil-'ālamīn.",
            'meaning' => "Semoga keselamatan, rahmat Allah, dan keberkahan-Nya tercurah kepada kalian. Dengan nama Allah Yang Maha Pengasih lagi Maha Penyayang. Segala puji bagi Allah, Tuhan semesta alam, yang telah mengumpulkan kami dalam majelis acara {$eventName} yang diberkahi ini di atas ketaatan dan kecintaan kepada-Nya. Shalawat dan salam semoga tercurah kepada nabi dan rasul termulia, junjungan kami Nabi Muhammad, beserta keluarga dan seluruh sahabatnya. Ya Tuhanku, lapangkanlah dadaku, mudahkanlah urusanku dalam kelancaran acara {$eventName} ini, dan lepaskanlah kekakuan dari lidahku agar mereka mengerti perkataanku. Ya Tuhan kami, berilah kami rahmat dari sisi-Mu dan sempurnakanlah petunjuk yang lurus bagi urusan kami. Ya Tuhanku, tambahkanlah ilmuku dan berilah aku pemahaman. Ya Allah, berilah kami manfaat dari apa yang Engkau ajarkan, ajarkanlah kami apa yang bermanfaat, dan tambahkanlah ilmu kami. Ya Allah, berkahilah kami dalam majelis {$eventName} ini, jadikanlah ia majelis yang penuh kebaikan, keberkahan, dan rahmat, jadikanlah hati kami saling menyatu dan niat kami ikhlas karena wajah-Mu yang mulia. Ya Tuhan kami, berilah kami kebaikan di dunia dan kebaikan di akhirat, dan lindungilah kami dari siksa neraka. Segala puji bagi Allah, Tuhan semesta alam.",
        ];

        return Script::formatPrayerSections($sections);
    }

    private function sambutanTemplate(Event $event, string $date, string $theme): string
    {
        $drafts = [];
        foreach ($this->welcomeSessions($event) as $index => $session) {
            $number = $index + 1;
            $speaker = $session['pic'];
            $drafts[] = "SAMBUTAN {$number} — {$session['title']} (PIC: {$speaker})\n\n"
                ."VERSI FORMAL\n\n"
                ."Assalamualaikum warahmatullahi wabarakatuh.\n\n"
                ."Yang kami hormati para tamu undangan dan seluruh peserta {$event->name}. Saya {$speaker}, mewakili panitia, mengucapkan terima kasih atas kehadiran Bapak/Ibu pada {$date}. Puji syukur kita panjatkan kepada Tuhan Yang Maha Esa atas terselenggaranya acara ini.\n\n"
                ."Melalui tema \"{$theme}\", kami berharap kegiatan ini memberi manfaat nyata bagi seluruh peserta. Terima kasih kepada semua pihak yang telah mendukung acara ini. Selamat mengikuti seluruh rangkaian kegiatan. Wassalamualaikum warahmatullahi wabarakatuh.\n\n"
                ."VERSI NONFORMAL\n\n"
                ."Selamat datang, Bapak/Ibu dan teman-teman semua. Saya {$speaker}, senang sekali bisa menyambut Anda di {$event->name}. Terima kasih sudah meluangkan waktu untuk hadir dan meramaikan acara ini.\n\n"
                ."Hari ini kita akan berbagi pengalaman seputar \"{$theme}\". Semoga acaranya terasa menyenangkan, kita mendapat ide baru, dan suasananya tetap santai. Yuk, ikuti rangkaian kegiatan dengan nyaman dan aktif. Selamat menikmati acara!";
        }

        return implode("\n\n", $drafts);
    }

    private function mcTemplate(Event $event): string
    {
        $out = ["Selamat datang para hadirin di {$event->name}.", ''];
        foreach ($event->sessions as $s) {
            $out[] = "[{$s->start_time}] ".$s->title;
            $out[] = $s->is_ishoma
                ? 'MC: Hadirin sekalian, kita memasuki waktu Ishoma. Silakan beristirahat, menunaikan salat, dan menikmati hidangan.'
                : "MC: Acara selanjutnya adalah {$s->title}".($s->pic ? ", yang dibawakan oleh {$s->pic}." : '.');
            $out[] = '';
        }
        $out[] = 'Demikian rangkaian acara kita. Terima kasih atas kehadiran Bapak/Ibu sekalian.';

        return implode("\n", $out);
    }
}