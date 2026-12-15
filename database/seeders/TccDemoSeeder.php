<?php

namespace Database\Seeders;

use App\ComplaintStatus;
use App\Models\City;
use App\Models\Complaint;
use App\Models\ComplaintDispute;
use App\Models\ComplaintEvent;
use App\Models\ComplaintMessage;
use App\Models\Department;
use App\Models\Municipality;
use App\Models\Neighborhood;
use App\Models\NeighborhoodSuggestion;
use App\Models\User;
use App\Models\UserNotification;
use App\Support\DepartmentDefaults;
use App\Support\NeighborhoodName;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Dados de demonstração do TCC para a região de Birigui/Araçatuba e São José do Rio Preto.
 *
 * Cria cidadãos, bairros oficiais, reclamações em todas as situações do ciclo de vida
 * (aberta, em andamento, encerrada, resolvida, não resolvida), com histórico, mensagens,
 * notificações e contestações, tudo datado ao longo dos últimos meses para a linha do tempo
 * parecer real. Ativa as prefeituras das cidades e, no fim, recalcula o ranking.
 *
 * Pode rodar mais de uma vez: cidadãos são atualizados pelo e-mail e as reclamações só são
 * geradas para cidadãos que ainda não têm nenhuma.
 *
 * Pelo tinker em produção:
 *   (new \Database\Seeders\TccDemoSeeder)->run();
 * ou
 *   Artisan::call('db:seed', ['--class' => 'TccDemoSeeder', '--force' => true]);
 */
class TccDemoSeeder extends Seeder
{
    /** Senha de todos os cidadãos de demonstração. */
    public const CITIZEN_PASSWORD = 'Demo@2026';

    /**
     * Senha das prefeituras das cidades abaixo. Deixe null para só ativar a prefeitura sem
     * mexer na senha atual (quem já tem acesso continua com a senha dele).
     */
    public const MUNICIPALITY_PASSWORD = 'Prefeitura@2026';

    /** Recalcula o ranking (app:calculate-ranking) no fim. */
    public const RUN_RANKING = true;

    /** Semente do gerador aleatório: mesma semente, mesmos dados. */
    public const RANDOM_SEED = 2026;

    /** Período em que as reclamações são distribuídas (meses para trás). */
    public const MONTHS_BACK = 6;

    /**
     * Cidades (todas de SP), com a quantidade de cidadãos e de reclamações, a taxa alvo de
     * resolução entre as reclamações já avaliadas e os bairros oficiais a cadastrar.
     * As taxas são diferentes de propósito, para o ranking ter ordem.
     */
    private const CITIES = [
        'Birigui' => [
            'citizens' => 9, 'complaints' => 32, 'solved_rate' => 0.80,
            'neighborhoods' => ['Centro', 'Vila Xavier', 'Jardim Toselar', 'Jardim Morumbi', 'Parque das Nações', 'Jardim Alvorada', 'Vila Sampaio', 'Jardim Pérola', 'São Cristóvão', 'Silvares', 'Jardim Vitória', 'Residencial Nova Birigui'],
        ],
        'Araçatuba' => [
            'citizens' => 8, 'complaints' => 28, 'solved_rate' => 0.60,
            'neighborhoods' => ['Centro', 'Vila Mendonça', 'Jardim Nova Yorque', 'Saudade', 'Higienópolis', 'Jardim Sumaré', 'Aviação', 'Bandeirantes', 'Vila Estádio', 'São Joaquim', 'Planalto', 'Jardim do Prado'],
        ],
        'São José do Rio Preto' => [
            'citizens' => 8, 'complaints' => 30, 'solved_rate' => 0.70,
            'neighborhoods' => ['Centro', 'Boa Vista', 'Vila Redentora', 'Jardim Tarraf', 'Higienópolis', 'Vila Nossa Senhora da Paz', 'Parque Industrial', 'Jardim Nazareth', 'Vila Imperial', 'Eldorado', 'Bosque da Saúde', 'Cidade Nova'],
        ],
        'Buritama' => [
            'citizens' => 3, 'complaints' => 9, 'solved_rate' => 0.75,
            'neighborhoods' => ['Centro', 'Jardim Primavera', 'Vila Nova', 'Jardim Santa Rita'],
        ],
        'Bilac' => [
            'citizens' => 3, 'complaints' => 7, 'solved_rate' => 1.00,
            'neighborhoods' => ['Centro', 'Jardim Paulista', 'Vila Operária', 'Jardim Santa Clara'],
        ],
        'Coroados' => [
            'citizens' => 2, 'complaints' => 6, 'solved_rate' => 0.50,
            'neighborhoods' => ['Centro', 'Jardim Bela Vista', 'Vila São José'],
        ],
        'Brejo Alegre' => [
            'citizens' => 2, 'complaints' => 5, 'solved_rate' => 0.67,
            'neighborhoods' => ['Centro', 'Jardim Nova Esperança', 'Vila Santa Luzia'],
        ],
    ];

    /** Distribuição das situações finais entre as reclamações de cada cidade. */
    private const STATUS_SHARE = [
        'open' => 0.18,
        'in_progress' => 0.17,
        'ended' => 0.12,
        // o restante (53%) já foi avaliado pelo cidadão: resolvido ou não resolvido, conforme solved_rate
    ];

    private const FIRST_NAMES = [
        'Ana', 'Bruno', 'Carla', 'Diego', 'Eduarda', 'Felipe', 'Gabriela', 'Henrique', 'Isabela', 'João',
        'Juliana', 'Lucas', 'Mariana', 'Mateus', 'Natália', 'Otávio', 'Patrícia', 'Rafael', 'Sabrina', 'Thiago',
        'Vanessa', 'Vinícius', 'Letícia', 'Marcelo', 'Camila', 'Rodrigo', 'Fernanda', 'Gustavo', 'Larissa', 'André',
        'Beatriz', 'Caio', 'Daniela', 'Everton', 'Flávia', 'Guilherme', 'Helena', 'Igor', 'Jéssica', 'Kauê',
    ];

    private const LAST_NAMES = [
        'Silva', 'Santos', 'Oliveira', 'Souza', 'Pereira', 'Lima', 'Carvalho', 'Ferreira', 'Rodrigues', 'Almeida',
        'Nascimento', 'Araújo', 'Ribeiro', 'Martins', 'Gomes', 'Barbosa', 'Rocha', 'Dias', 'Moreira', 'Cardoso',
        'Teixeira', 'Mendes', 'Castro', 'Campos', 'Freitas', 'Pinto', 'Nunes', 'Machado', 'Correia', 'Batista',
    ];

    private const STREETS = [
        'Rua Barão do Rio Branco', 'Avenida Nove de Julho', 'Rua Saudades', 'Rua Marechal Deodoro', 'Avenida Brasil',
        'Rua Quinze de Novembro', 'Rua Tiradentes', 'Avenida Getúlio Vargas', 'Rua Duque de Caxias', 'Rua Sete de Setembro',
        'Avenida dos Fundadores', 'Rua Santos Dumont', 'Rua Bandeirantes', 'Avenida Alcides Fagundes Chagas', 'Rua José Bonifácio',
        'Rua Floriano Peixoto', 'Avenida Antônio Pires Gomes', 'Rua Dom Pedro II', 'Rua Presidente Vargas', 'Avenida Minas Gerais',
    ];

    /**
     * Modelos de reclamação por departamento padrão (DepartmentDefaults). Cada um tem título,
     * descrição, mensagem típica da prefeitura e texto de encerramento.
     */
    private const TEMPLATES = [
        'Infraestrutura' => [
            ['Buraco grande no asfalto', 'Há um buraco com mais de meio metro de largura na pista, bem na curva. Já vi dois motociclistas quase caírem e, quando chove, ele enche de água e fica invisível. Pedimos tapa-buraco com urgência.', 'Equipe de tapa-buraco programada para a próxima semana. Vamos sinalizar o local hoje.', 'Buraco tapado e via recapeada no trecho.'],
            ['Poste com lâmpada queimada', 'O poste em frente ao número indicado está apagado há mais de duas semanas. A rua fica completamente escura à noite e os moradores estão com medo de sair.', 'Solicitação encaminhada à equipe de iluminação pública. Prazo de atendimento: 5 dias úteis.', 'Lâmpada substituída e luminária testada.'],
            ['Vazamento de água na calçada', 'Água limpa brotando da calçada há dias, escorrendo pela sarjeta o dia inteiro. Além do desperdício, está soltando o piso da calçada.', 'Vazamento localizado na rede de distribuição. Reparo agendado.', 'Rede reparada e calçada refeita.'],
            ['Bueiro entupido alagando a rua', 'Toda chuva a boca de lobo transborda e a água invade as garagens das casas. O bueiro está cheio de terra e folhas, precisa de limpeza.', 'Equipe de drenagem vai fazer a desobstrução da galeria.', 'Boca de lobo limpa e galeria desobstruída.'],
            ['Calçada quebrada e com raiz exposta', 'A raiz da árvore levantou a calçada e deixou um degrau de uns 20 cm. Uma senhora idosa já tropeçou e caiu no local.', 'Vistoria realizada. Vamos recompor a calçada com desvio da raiz.', 'Calçada reconstruída e nivelada.'],
            ['Ponto de ônibus sem cobertura', 'O abrigo do ponto de ônibus foi derrubado por um caminhão há um mês e nunca mais foi recolocado. Quem espera o ônibus fica no sol e na chuva.', 'Novo abrigo já foi solicitado ao fornecedor.', 'Abrigo instalado.'],
            ['Rua de terra sem manutenção', 'A rua está cheia de valetas e erosão. Ambulância e caminhão de lixo têm dificuldade de passar quando chove.', 'Motoniveladora programada para o setor.', 'Via nivelada e cascalhada.'],
        ],
        'Meio Ambiente' => [
            ['Entulho acumulado na esquina', 'Faz semanas que jogam entulho e móveis velhos nessa esquina. Já tem rato e mau cheiro, e está virando ponto viciado de descarte.', 'Recolhimento agendado. Vamos instalar placa de proibido jogar lixo no local.', 'Entulho recolhido e placa instalada.'],
            ['Mato alto em terreno público', 'O terreno da prefeitura ao lado da escola está com mato de mais de um metro. Tem escorpião aparecendo nas casas vizinhas.', 'Roçada programada para esta semana.', 'Terreno roçado e limpo.'],
            ['Árvore com galho prestes a cair', 'Galho grosso rachado pendendo sobre a calçada e a fiação. Com vento forte pode cair em cima de alguém.', 'Equipe de poda acionada. Local isolado com fita.', 'Poda realizada e galhos recolhidos.'],
            ['Coleta de lixo não está passando', 'O caminhão de lixo não passa na nossa rua há mais de uma semana. Os sacos estão acumulando e os cachorros rasgam tudo.', 'Verificamos a rota com a empresa de coleta e o itinerário foi corrigido.', 'Coleta normalizada.'],
            ['Queimada em terreno baldio', 'Toda semana botam fogo no terreno baldio. A fumaça entra nas casas e tem criança com problema respiratório na rua.', 'Fiscalização ambiental notificou o proprietário do terreno.', 'Proprietário multado e terreno limpo.'],
        ],
        'Segurança Pública' => [
            ['Semáforo apagado no cruzamento', 'O semáforo do cruzamento está apagado desde ontem. Já teve uma batida leve hoje de manhã. É um cruzamento muito movimentado.', 'Equipe de trânsito a caminho para reparo emergencial.', 'Semáforo reparado e em funcionamento.'],
            ['Falta faixa de pedestre perto da escola', 'Na saída da escola as crianças atravessam no meio dos carros. Não tem faixa, lombada nem sinalização de área escolar.', 'Solicitação encaminhada à engenharia de tráfego para estudo do local.', 'Faixa elevada e sinalização de área escolar implantadas.'],
            ['Carro abandonado há meses', 'Um carro sem rodas e com vidros quebrados está largado na rua há meses. Acumula água parada e virou esconderijo.', 'Veículo notificado. Se não houver retirada em 15 dias, será removido ao pátio.', 'Veículo removido pela fiscalização.'],
            ['Som alto todas as madrugadas', 'Um bar da rua coloca som altíssimo até as 4 da manhã de quinta a domingo. Ninguém consegue dormir.', 'Guarda Municipal realizou vistoria e o estabelecimento foi notificado.', 'Estabelecimento autuado e horário de funcionamento regularizado.'],
        ],
        'Saúde' => [
            ['Água parada em terreno gerando dengue', 'Tem uma piscina abandonada num terreno com água parada e verde. Já tem três casos de dengue na rua.', 'Agentes de endemias visitaram o imóvel e aplicaram larvicida.', 'Foco eliminado e proprietário notificado.'],
            ['Falta de médico no posto de saúde', 'O posto está sem clínico geral há duas semanas. As pessoas chegam de madrugada e voltam para casa sem atendimento.', 'Profissional substituto foi designado para a unidade.', 'Atendimento normalizado na UBS.'],
            ['Cães abandonados na praça', 'Uma matilha de cachorros abandonados vive na praça e já avançou em crianças. Precisa de recolhimento e castração.', 'Equipe de zoonoses fará o recolhimento e os animais serão encaminhados para adoção.', 'Animais recolhidos, castrados e disponíveis para adoção.'],
        ],
        'Educação' => [
            ['Sem vaga na creche do bairro', 'Estou na fila da creche há oito meses e não consigo vaga para minha filha. Preciso trabalhar e não tenho com quem deixar.', 'Sua solicitação foi incluída na lista prioritária. Novas salas serão abertas no próximo semestre.', 'Vaga disponibilizada em unidade próxima.'],
            ['Transporte escolar não está passando', 'O ônibus escolar da zona rural faltou três dias esta semana sem aviso. As crianças perderam aula.', 'Veículo em manutenção. Ônibus reserva passou a fazer a rota.', 'Rota normalizada com veículo regular.'],
        ],
        'Esporte' => [
            ['Quadra do bairro sem iluminação', 'A quadra poliesportiva está com todos os refletores queimados. Os jovens ficam sem opção de lazer à noite.', 'Troca dos refletores agendada.', 'Refletores substituídos por LED.'],
            ['Parquinho com brinquedos quebrados', 'O parquinho da praça tem balanço sem assento e escorregador com ferro exposto. Perigoso para as crianças.', 'Brinquedos interditados até a manutenção.', 'Brinquedos reformados e liberados.'],
        ],
        'Cultura' => [
            ['Pichação no prédio da biblioteca', 'A fachada da biblioteca municipal foi toda pichada no fim de semana. Fica feio e dá sensação de abandono.', 'Pintura da fachada agendada.', 'Fachada repintada.'],
        ],
        'Economia' => [
            ['Cobrança de IPTU em duplicidade', 'Recebi dois carnês de IPTU para o mesmo imóvel, com valores diferentes. Fui à prefeitura e ninguém soube explicar.', 'Cadastro imobiliário em análise pelo setor de tributos.', 'Cadastro corrigido e carnê indevido cancelado.'],
        ],
    ];

    private const CITIZEN_FOLLOW_UPS = [
        'Obrigado pelo retorno. Fico no aguardo.',
        'Passei no local hoje e o problema continua. Alguma previsão?',
        'Perfeito, muito obrigado pela atenção!',
        'Mandei mais uma foto por e-mail mostrando a situação atual.',
        'Os vizinhos também estão acompanhando por aqui. Obrigado!',
    ];

    private const REJECT_NOTES = [
        'O problema voltou dois dias depois do serviço.',
        'Fizeram só uma parte, o restante continua igual.',
        'Passei no local e nada foi feito.',
        'O serviço foi feito em outro endereço, não no indicado.',
    ];

    private const DISPUTE_REASONS = [
        'O serviço foi executado conforme ordem de serviço anexa. Segue relatório fotográfico da equipe.',
        'A equipe esteve no local e concluiu o reparo. O cidadão pode ter avaliado antes da conclusão.',
        'O problema relatado na reavaliação é distinto do original e será tratado em nova solicitação.',
    ];

    private const FREE_DISTRICTS = ['Chácaras Recreio', 'Jardim das Oliveiras', 'Loteamento Bela Vista II', 'Recanto dos Pássaros'];

    private Carbon $now;

    private ?User $admin = null;

    public function run(): void
    {
        mt_srand(self::RANDOM_SEED);
        $this->now = now();
        $this->admin = User::where('role', 'admin')->orderBy('id')->first();

        $stats = ['citizens' => 0, 'complaints' => 0, 'municipalities' => 0, 'neighborhoods' => 0, 'skipped_cities' => []];

        foreach (self::CITIES as $cityName => $config) {
            $city = City::whereHas('state', fn ($q) => $q->where('uf', 'SP'))->where('name', $cityName)->first();
            if (! $city) {
                $stats['skipped_cities'][] = $cityName;
                $this->log("Cidade não encontrada no banco: {$cityName} (pulada).", 'warn');

                continue;
            }

            $municipality = $this->prepareMunicipality($city);
            if (! $municipality) {
                $stats['skipped_cities'][] = $cityName;
                $this->log("Prefeitura de {$cityName} não encontrada e não pôde ser criada (pulada).", 'warn');

                continue;
            }
            $stats['municipalities']++;

            $stats['neighborhoods'] += $this->ensureNeighborhoods($city, $config['neighborhoods']);
            $neighborhoods = Neighborhood::where('city_id', $city->id)->get();
            $departments = $municipality->departments()->get()->keyBy('name');

            $citizens = $this->createCitizens($city, $config['citizens']);
            $stats['citizens'] += $citizens->count();

            $eligible = $citizens->filter(fn (User $u) => ! $u->complaints()->exists())->values();
            if ($eligible->isEmpty()) {
                $this->log("{$cityName}: cidadãos já têm reclamações, nada gerado.");

                continue;
            }

            $plan = $this->buildStatusPlan($config['complaints'], $config['solved_rate']);
            foreach ($plan as $i => $target) {
                $citizen = $eligible[$i % $eligible->count()];
                $this->createComplaint($citizen, $city, $municipality, $departments, $neighborhoods, $target);
                $stats['complaints']++;
            }

            $this->log("{$cityName}: {$citizens->count()} cidadãos, ".count($plan).' reclamações.');
        }

        if (self::RUN_RANKING && $stats['complaints'] > 0) {
            $this->log('Recalculando ranking...');
            Artisan::call('app:calculate-ranking');
        }

        $this->log(sprintf(
            'Concluído: %d prefeituras ativadas, %d bairros, %d cidadãos, %d reclamações novas.',
            $stats['municipalities'], $stats['neighborhoods'], $stats['citizens'], $stats['complaints']
        ));
        if ($stats['skipped_cities']) {
            $this->log('Cidades puladas: '.implode(', ', $stats['skipped_cities']), 'warn');
        }
    }

    // ---------------------------------------------------------------------
    // Prefeituras, bairros e cidadãos
    // ---------------------------------------------------------------------

    private function prepareMunicipality(City $city): ?Municipality
    {
        $municipality = Municipality::where('city_id', $city->id)->first();

        if (! $municipality) {
            $municipality = Municipality::create([
                'name' => $city->name,
                'email' => Str::slug($city->name.'-'.$city->state->uf).'@mail.com',
                'password' => Hash::make(self::MUNICIPALITY_PASSWORD ?? Str::random(40)),
                'photo_url' => '',
                'city_id' => $city->id,
            ]);
        }

        $data = ['active' => true];
        if (self::MUNICIPALITY_PASSWORD !== null) {
            $data['password'] = Hash::make(self::MUNICIPALITY_PASSWORD);
        }
        $municipality->forceFill($data)->save();

        // Garante os departamentos padrão (a prefeitura pode ter sido criada agora).
        $existing = $municipality->departments()->pluck('name')->all();
        foreach (DepartmentDefaults::DEPARTMENTS as $name => $texts) {
            if (! in_array($name, $existing, true)) {
                Department::create([
                    'name' => $name,
                    'description' => $texts['description'],
                    'keywords' => $texts['keywords'],
                    'municipality_id' => $municipality->id,
                    'is_default' => true,
                ]);
            }
        }

        return $municipality;
    }

    private function ensureNeighborhoods(City $city, array $names): int
    {
        $rows = array_map(fn ($n) => ['city_id' => $city->id, 'name' => $n], $names);
        $before = Neighborhood::where('city_id', $city->id)->count();
        Neighborhood::upsert($rows, ['city_id', 'name'], ['name']);

        return Neighborhood::where('city_id', $city->id)->count() - $before;
    }

    /** @return \Illuminate\Support\Collection<int, User> */
    private function createCitizens(City $city, int $count)
    {
        $passwordHash = Hash::make(self::CITIZEN_PASSWORD);
        $citizens = collect();

        // Nomes e e-mails saem de uma sequência própria por cidade, para que uma nova execução
        // encontre exatamente os mesmos cidadãos (idempotência), independentemente do que
        // mais foi sorteado antes.
        mt_srand(self::RANDOM_SEED + $city->id);
        $people = [];
        for ($i = 1; $i <= $count; $i++) {
            $first = self::FIRST_NAMES[mt_rand(0, count(self::FIRST_NAMES) - 1)];
            $last = self::LAST_NAMES[mt_rand(0, count(self::LAST_NAMES) - 1)];
            $last2 = self::LAST_NAMES[mt_rand(0, count(self::LAST_NAMES) - 1)];
            $people[] = [
                'name' => "{$first} {$last}".($last2 !== $last ? " {$last2}" : ''),
                'email' => sprintf('%s.%s%d@%s.demo.tcc', $this->ascii($first), $this->ascii($last), $i, $city->slug),
            ];
        }

        foreach ($people as ['name' => $name, 'email' => $email]) {
            $registeredAt = $this->now->copy()->subMonths(self::MONTHS_BACK)->addDays(mt_rand(0, 20))->setTime(mt_rand(8, 21), mt_rand(0, 59));

            $user = User::withTrashed()->where('email', $email)->first();
            if ($user) {
                if ($user->trashed()) {
                    $user->restore();
                }
                $user->forceFill(['name' => $name, 'city_id' => $city->id, 'password' => $passwordHash])->save();
            } else {
                $user = new User([
                    'name' => $name,
                    'email' => $email,
                    'password' => $passwordHash,
                    'cpf' => $this->cpf(),
                    'birth_date' => $this->now->copy()->subYears(mt_rand(19, 68))->subDays(mt_rand(0, 364))->format('Y-m-d'),
                    'address' => self::STREETS[mt_rand(0, count(self::STREETS) - 1)].', '.mt_rand(10, 2500),
                    'consent_at' => $registeredAt,
                    'role' => 'user',
                    'city_id' => $city->id,
                ]);
                $user->email_verified_at = $registeredAt->copy()->addMinutes(mt_rand(2, 40));
                $user->created_at = $registeredAt;
                $user->updated_at = $registeredAt;
                $user->save();
            }

            $citizens->push($user);
        }

        return $citizens;
    }

    // ---------------------------------------------------------------------
    // Reclamações
    // ---------------------------------------------------------------------

    /**
     * Monta a lista de situações finais de uma cidade, na ordem em que serão criadas.
     * Também marca quais "não resolvidas" ganham contestação da prefeitura.
     */
    private function buildStatusPlan(int $total, float $solvedRate): array
    {
        $open = (int) round($total * self::STATUS_SHARE['open']);
        $inProgress = (int) round($total * self::STATUS_SHARE['in_progress']);
        $ended = (int) round($total * self::STATUS_SHARE['ended']);
        $evaluated = max(0, $total - $open - $inProgress - $ended);
        $solved = (int) round($evaluated * $solvedRate);
        $rejected = $evaluated - $solved;

        $plan = array_merge(
            array_fill(0, $open, ['status' => ComplaintStatus::OPEN]),
            array_fill(0, $inProgress, ['status' => ComplaintStatus::IN_PROGRESS]),
            array_fill(0, $ended, ['status' => ComplaintStatus::ENDED]),
            array_fill(0, $solved, ['status' => ComplaintStatus::SOLVED]),
            array_fill(0, $rejected, ['status' => ComplaintStatus::REJECTED]),
        );

        // Contestações: a primeira "não resolvida" fica pendente para o admin, a segunda foi
        // ignorada pelo admin, a terceira foi aprovada (virou resolvida).
        $disputeKinds = ['pending', 'ignored', 'approved'];
        $k = 0;
        foreach ($plan as $i => $item) {
            if ($item['status'] === ComplaintStatus::REJECTED && $k < count($disputeKinds)) {
                $plan[$i]['dispute'] = $disputeKinds[$k++];
            }
        }

        shuffle($plan);

        return $plan;
    }

    private function createComplaint(User $citizen, City $city, Municipality $municipality, $departments, $neighborhoods, array $target): void
    {
        $departmentName = array_rand(self::TEMPLATES);
        $templates = self::TEMPLATES[$departmentName];
        $template = $templates[mt_rand(0, count($templates) - 1)];
        [$title, $description, $municipalityReply, $closingNote] = $template;

        $department = $departments->get($departmentName) ?? $departments->get('Outros') ?? $departments->first();

        $finalStatus = $target['status'];
        $dispute = $target['dispute'] ?? null;

        // Quanto mais avançada a situação, mais antiga a reclamação tende a ser.
        $maxAgeDays = self::MONTHS_BACK * 30;
        $minAgeDays = match ($finalStatus) {
            ComplaintStatus::OPEN => 0,
            ComplaintStatus::IN_PROGRESS => 3,
            ComplaintStatus::ENDED => 10,
            default => 20,
        };
        $createdAt = $this->now->copy()->subDays(mt_rand($minAgeDays, $maxAgeDays))->setTime(mt_rand(7, 22), mt_rand(0, 59));
        // Reclamação nunca antes do cadastro do cidadão.
        if ($createdAt->lt($citizen->created_at)) {
            $createdAt = $citizen->created_at->copy()->addHours(mt_rand(1, 72));
        }

        // Uma em cada oito usa bairro em texto livre (vira sugestão para a prefeitura).
        $useFreeDistrict = $neighborhoods->isEmpty() || mt_rand(1, 8) === 1;
        $neighborhood = $useFreeDistrict ? null : $neighborhoods[mt_rand(0, $neighborhoods->count() - 1)];
        $district = $useFreeDistrict ? NeighborhoodName::normalize(self::FREE_DISTRICTS[mt_rand(0, count(self::FREE_DISTRICTS) - 1)]) : null;

        DB::transaction(function () use (
            $citizen, $city, $municipality, $department, $neighborhood, $district, $title, $description,
            $municipalityReply, $closingNote, $finalStatus, $dispute, $createdAt
        ) {
            $complaint = new Complaint([
                'title' => $title,
                'description' => $description,
                'address' => self::STREETS[mt_rand(0, count(self::STREETS) - 1)].', '.mt_rand(10, 3000),
                'user_id' => $citizen->id,
                'department_id' => $department->id,
                'neighborhood_id' => $neighborhood?->id,
                'district' => $district,
                'status_id' => ComplaintStatus::OPEN,
            ]);
            $complaint->created_at = $createdAt;
            $complaint->updated_at = $createdAt;
            $complaint->save();

            if ($district) {
                $suggestion = NeighborhoodSuggestion::firstOrNew(['city_id' => $city->id, 'name' => $district]);
                if ($suggestion->exists) {
                    $suggestion->increment('hits');
                } else {
                    $suggestion->status = 'pending';
                    $suggestion->hits = 1;
                    $suggestion->save();
                }
            }

            $actorUser = ['type' => 'user', 'id' => $citizen->id, 'name' => $citizen->name];
            $actorMuni = ['type' => 'municipality', 'id' => $municipality->id, 'name' => $municipality->name];
            $actorAdmin = ['type' => 'admin', 'id' => $this->admin?->id, 'name' => $this->admin?->name ?? 'Administrador'];

            $t = $createdAt->copy();
            $this->event($complaint, 'created', $actorUser, $t, null, ComplaintStatus::OPEN);
            $lastActivity = $t->copy();
            $muniSeen = null;

            if ($finalStatus === ComplaintStatus::OPEN) {
                // Metade das abertas já foi vista pela prefeitura; a outra metade aparece como novidade.
                if (mt_rand(0, 1) === 1) {
                    $muniSeen = $t->copy()->addHours(mt_rand(2, 48));
                }
                $this->finish($complaint, ComplaintStatus::OPEN, $lastActivity, $muniSeen);

                return;
            }

            // Prefeitura inicia o atendimento.
            $t = $this->advance($t, 1, 6);
            $this->event($complaint, 'status_change', $actorMuni, $t, ComplaintStatus::OPEN, ComplaintStatus::IN_PROGRESS);
            $this->notify($citizen, $complaint, 'status_changed', "A prefeitura iniciou o atendimento da sua reclamação #{$complaint->id}", $t, $finalStatus !== ComplaintStatus::IN_PROGRESS || mt_rand(0, 2) > 0);

            // Prefeitura responde na conversa; às vezes o cidadão replica.
            $t = $this->advance($t, 0, 2);
            $this->message($complaint, $actorMuni, $municipalityReply, $t);
            $this->notify($citizen, $complaint, 'message_received', "A prefeitura respondeu sua reclamação #{$complaint->id}", $t, true, Str::limit($municipalityReply, 140));
            if (mt_rand(0, 2) > 0) {
                $t = $this->advance($t, 0, 2);
                $this->message($complaint, $actorUser, self::CITIZEN_FOLLOW_UPS[mt_rand(0, count(self::CITIZEN_FOLLOW_UPS) - 1)], $t);
            }
            $lastActivity = $t->copy();
            $muniSeen = $t->copy()->addHours(mt_rand(1, 24));

            if ($finalStatus === ComplaintStatus::IN_PROGRESS) {
                $this->finish($complaint, ComplaintStatus::IN_PROGRESS, $lastActivity, $muniSeen);

                return;
            }

            // Prefeitura encerra os trabalhos.
            $t = $this->advance($t, 2, 15);
            $this->event($complaint, 'status_change', $actorMuni, $t, ComplaintStatus::IN_PROGRESS, ComplaintStatus::ENDED, $closingNote);
            $this->message($complaint, $actorMuni, $closingNote.' Por favor, avalie se o problema foi resolvido.', $t);
            $this->notify($citizen, $complaint, 'status_changed', "A prefeitura encerrou os trabalhos na sua reclamação #{$complaint->id} — avalie a resolução", $t, $finalStatus !== ComplaintStatus::ENDED || mt_rand(0, 1) === 1);
            $lastActivity = $t->copy();
            $muniSeen = $t->copy();

            if ($finalStatus === ComplaintStatus::ENDED) {
                $this->finish($complaint, ComplaintStatus::ENDED, $lastActivity, $muniSeen);

                return;
            }

            // Cidadão avalia.
            $t = $this->advance($t, 0, 7);
            if ($finalStatus === ComplaintStatus::SOLVED) {
                $this->event($complaint, 'status_change', $actorUser, $t, ComplaintStatus::ENDED, ComplaintStatus::SOLVED);
                if (mt_rand(0, 1) === 1) {
                    $this->message($complaint, $actorUser, 'Confirmo que foi resolvido. Obrigado!', $t->copy()->addMinutes(mt_rand(1, 30)));
                }
                $this->finish($complaint, ComplaintStatus::SOLVED, $t, $t->copy()->addHours(mt_rand(1, 48)));

                return;
            }

            // Não resolvida.
            $rejectNote = self::REJECT_NOTES[mt_rand(0, count(self::REJECT_NOTES) - 1)];
            $this->event($complaint, 'status_change', $actorUser, $t, ComplaintStatus::ENDED, ComplaintStatus::REJECTED, $rejectNote);
            $this->message($complaint, $actorUser, $rejectNote, $t->copy()->addMinutes(mt_rand(1, 20)));
            $lastActivity = $t->copy();
            $muniSeen = mt_rand(0, 1) === 1 ? $t->copy()->addHours(mt_rand(1, 72)) : null;

            if (! $dispute) {
                $this->finish($complaint, ComplaintStatus::REJECTED, $lastActivity, $muniSeen);

                return;
            }

            // Prefeitura contesta a avaliação.
            $t = $this->advance($t, 1, 4);
            $reason = self::DISPUTE_REASONS[mt_rand(0, count(self::DISPUTE_REASONS) - 1)];
            $disputeModel = new ComplaintDispute([
                'complaint_id' => $complaint->id,
                'municipality_id' => $municipality->id,
                'reason' => $reason,
                'status' => 'pending',
            ]);
            $disputeModel->created_at = $t;
            $disputeModel->updated_at = $t;
            $disputeModel->save();
            $this->event($complaint, 'dispute_opened', $actorMuni, $t, null, null, $reason);
            $this->notify($citizen, $complaint, 'dispute_opened', "A prefeitura contestou a avaliação da sua reclamação #{$complaint->id}", $t, $dispute !== 'pending');
            $muniSeen = $t->copy();

            if ($dispute === 'pending') {
                $this->finish($complaint, ComplaintStatus::REJECTED, $t, $muniSeen);

                return;
            }

            // Admin decide.
            $t = $this->advance($t, 1, 5);
            if ($dispute === 'ignored') {
                $this->event($complaint, 'dispute_resolved', $actorAdmin, $t, null, null, 'Contestação ignorada pelo administrador');
                $this->notify($citizen, $complaint, 'dispute_resolved', "O administrador manteve a sua avaliação da reclamação #{$complaint->id} como não resolvida", $t, true);
                $final = ComplaintStatus::REJECTED;
            } else {
                $this->event($complaint, 'status_change', $actorAdmin, $t, ComplaintStatus::REJECTED, ComplaintStatus::SOLVED, 'Marcada como resolvida pelo administrador após contestação');
                $this->event($complaint, 'dispute_resolved', $actorAdmin, $t->copy()->addSecond(), null, null, 'Aprovada');
                $this->notify($citizen, $complaint, 'status_changed', "Sua reclamação #{$complaint->id} foi marcada como resolvida", $t, true);
                $final = ComplaintStatus::SOLVED;
            }

            $disputeModel->forceFill([
                'status' => $dispute,
                'resolved_by' => $this->admin?->id,
                'resolved_at' => $t,
                'updated_at' => $t,
            ])->save();

            $this->finish($complaint, $final, $t, null);
        });
    }

    // ---------------------------------------------------------------------
    // Auxiliares
    // ---------------------------------------------------------------------

    /** Grava situação final, datas de atividade e updated_at sem passar pelos eventos do model. */
    private function finish(Complaint $complaint, int $status, Carbon $lastActivity, ?Carbon $municipalitySeen): void
    {
        DB::table('complaints')->where('id', $complaint->id)->update([
            'status_id' => $status,
            'last_activity_at' => $lastActivity,
            'municipality_seen_at' => $municipalitySeen,
            'updated_at' => $lastActivity,
        ]);
    }

    private function event(Complaint $complaint, string $type, array $actor, Carbon $at, ?int $from = null, ?int $to = null, ?string $note = null): void
    {
        $event = new ComplaintEvent([
            'complaint_id' => $complaint->id,
            'type' => $type,
            'from_status' => $from,
            'to_status' => $to,
            'actor_type' => $actor['type'],
            'actor_id' => $actor['id'],
            'actor_name' => $actor['name'],
            'note' => $note,
        ]);
        $event->created_at = $at;
        $event->updated_at = $at;
        $event->save();
    }

    private function message(Complaint $complaint, array $actor, string $body, Carbon $at): void
    {
        $message = new ComplaintMessage([
            'complaint_id' => $complaint->id,
            'author_type' => $actor['type'],
            'author_id' => $actor['id'],
            'author_name' => $actor['name'],
            'is_admin' => $actor['type'] === 'admin',
            'body' => $body,
        ]);
        $message->created_at = $at;
        $message->updated_at = $at;
        $message->save();
    }

    private function notify(User $citizen, Complaint $complaint, string $type, string $title, Carbon $at, bool $read, ?string $body = null): void
    {
        $notification = new UserNotification([
            'user_id' => $citizen->id,
            'complaint_id' => $complaint->id,
            'type' => $type,
            'title' => $title,
            'body' => $body ?? Str::limit($complaint->title, 140),
            'link' => '/complaints/show/'.$complaint->id,
            'read_at' => $read ? $at->copy()->addHours(mt_rand(1, 36)) : null,
        ]);
        $notification->created_at = $at;
        $notification->updated_at = $at;
        $notification->save();
    }

    /**
     * Avança o relógio alguns dias (mais um pouco de horas), sem passar de agora e sem cair
     * de madrugada (ninguém da prefeitura responde às 3h).
     */
    private function advance(Carbon $from, int $minDays, int $maxDays): Carbon
    {
        $next = $from->copy()->addDays(mt_rand($minDays, $maxDays))->addMinutes(mt_rand(30, 600));
        if ($next->hour < 7 || $next->hour > 21) {
            $next->setTime(mt_rand(8, 18), mt_rand(0, 59));
            if ($next->lte($from)) {
                $next = $from->copy()->addDay()->setTime(mt_rand(8, 18), mt_rand(0, 59));
            }
        }

        return $next->gt($this->now) ? $this->now->copy()->subMinutes(mt_rand(5, 120)) : $next;
    }

    /** CPF com dígitos verificadores válidos, para passar em qualquer validação de formato. */
    private function cpf(): string
    {
        do {
            $n = [];
            for ($i = 0; $i < 9; $i++) {
                $n[] = random_int(0, 9); // fora da sequência semeada: não desalinha os nomes
            }
            for ($j = 0; $j < 2; $j++) {
                $sum = 0;
                $len = count($n);
                for ($i = 0; $i < $len; $i++) {
                    $sum += $n[$i] * (($len + 1) - $i);
                }
                $rest = $sum % 11;
                $n[] = $rest < 2 ? 0 : 11 - $rest;
            }
            $cpf = implode('', $n);
        } while (count(array_unique($n)) === 1 || User::withTrashed()->where('cpf', $cpf)->exists());

        return $cpf;
    }

    private function ascii(string $value): string
    {
        return Str::slug($value, '');
    }

    /** Funciona tanto pelo artisan (db:seed) quanto instanciado direto no tinker. */
    private function log(string $message, string $level = 'info'): void
    {
        if (isset($this->command)) {
            $this->command->{$level}($message);

            return;
        }

        echo ($level === 'warn' ? '[aviso] ' : '').$message.PHP_EOL;
    }
}
