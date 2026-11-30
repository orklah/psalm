# Historique des perfs de Psalm master

Mesure en continu les étapes de l’historique first-parent de `vimeo/psalm` master depuis `7.0.0` (surtout des merges de PR), chacune contre son premier parent, avec le harness `bin/perf` de vimeo/psalm master (même corpus, base et head côte à côte sur le même runner). Les résultats s’accumulent dans `data/`, la chronologie est dans `timeline.json` et ci-dessous.

## Fonctionnement

`.github/workflows/perf-history.yml` tourne en continu, une seule mesure à la fois (groupe de concurrence `perf-history`) : chaque run enregistré relance le suivant, et un cron toutes les 5 minutes reprend la main si la chaîne s’arrête. `bin/pick.php` choisit quoi mesurer, dans cet ordre :

1. **confirm** : une étape suspecte sur une seule mesure est re-mesurée (jusqu’à 4 fois) ;
2. **queued** : les entrées de `queue.json`, dans l’ordre, chacune jusqu’à `times` mesures (2 par défaut). `head` seul mesure une étape contre son premier parent, `base` + `head` un intervalle. Une entrée servie peut rester dans le fichier ;
3. **step (new merge)** : les étapes non mesurées des dernières 6 h, la plus récente d’abord (pour alerter vite sur les nouveaux merges ; au-delà, elles rejoignent le tirage) ;
4. tirage aléatoire :
   - 7 % **control** : re-mesure d’une étape déjà mesurée ;
   - 3 % **aa** : le même commit des deux côtés, pour mesurer le bruit ;
   - 15 % **span** : un intervalle de 8 à 64 étapes, ou tout depuis `7.0.0` (une fois sur cinq) ;
   - sinon **step** : une étape non mesurée, prise 6 fois sur 10 dans un span dont les étapes mesurées n’expliquent pas l’écart.

**Versions figées** : tout l’historique tourne en PHP 8.5 (des commits de mi-novembre plantent en 8.6 sur la dépréciation de `SORT_LOCALE_STRING`), et le corpus (projets et leurs `ref`) est toujours celui de `bin/perf/corpus.yml` sur master au moment du run, quel que soit l’âge des commits mesurés. Les dépendances de Psalm comme celles des projets sont résolues au moment du run, les mêmes pour base et head (sauf si le `composer.json` de Psalm diffère entre les deux).

Les étapes qui ne touchent que `docs/`, `tests/`, `.github/`, `.agents/`, `skills/`, `bin/perf/` ou des `.md` sont ignorées.

**Raisons d’alerte** (sur une mesure) : un projet à plus de +2 % de mémoire Psalm, la moyenne des projets à plus de +1 % de mémoire ou +5 % de temps, ou head qui plante ou dépasse le temps alors que base passe. Une raison est **confirmée** quand elle apparaît sur au moins 2 mesures et sur la majorité ; le workflow ouvre alors une issue sur ce fork (une par étape, `alerted.json` garde la trace).

**Effets** : log du ratio head/base par projet, moyenné sur les mesures de l’étape ; l’indice d’une étape est la moyenne sur les projets (chaque projet pèse autant). Seules les mesures sur la `ref` actuelle d’un projet du corpus comptent : un projet mis à jour dans `corpus.yml` repart de zéro.

Lancer une mesure à la main : `gh workflow run perf-history.yml --repo orklah/psalm --ref perf-history -f base=<sha> -f head=<sha>`.

Les seuils et les parts du tirage sont en tête de `bin/lib.php` et `bin/pick.php`.

<!-- generated:start -->

_Mis à jour le 2026-11-30 08:46 UTC — 348 mesures, 244/1389 étapes pertinentes mesurées (1451 étapes depuis `7.0.0`, jusqu’à [`1a5cfe993f`](https://github.com/vimeo/psalm/commit/1a5cfe993f8cb566807633682812463c4c73ac50))._

Bruit mesuré (A/A, 6 mesures) : écart-type 0.00 % en mémoire, 0.43 % en temps.

## Régressions confirmées

| Étape | Date | Sujet | Mémoire | Temps | Pire projet (mémoire) | Mesures | Raisons |
|---|---|---|---|---|---|---|---|
| [#13539](https://github.com/vimeo/psalm/pull/13539) | 2026-11-25 | [7.x] Report taint flows after the resolution's fixed point: resoluti… | +0.5 % | -0.1 % | drupal +2.9 % | [1](https://github.com/orklah/psalm/actions/runs/46203573357) [2](https://github.com/orklah/psalm/actions/runs/46203973505) | mb:drupal |
| [#14311](https://github.com/vimeo/psalm/pull/14311) | 2026-11-24 | fix(cast): intval, floatval and doubleval report what the casts report | +0.0 % | +0.3 % | guzzle-promises +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46334713078) [2](https://github.com/orklah/psalm/actions/runs/46335365805) | crash:laravel, crash:symfony, crash:psl, crash:php-parser, crash:tempest, crash:drupal, crash:wordpress |

## À confirmer

Rien en attente.

## Courbes cumulées (étapes mesurées seulement)

Somme des effets des étapes mesurées, moyenne sur les projets (chaque projet pèse autant), en fin de journée.

```mermaid
xychart-beta
    title "Mémoire cumulée depuis 7.0.0 (%)"
    x-axis ["11-02", "11-03", "11-04", "11-05", "11-06", "11-07", "11-08", "11-09", "11-10", "11-11", "11-12", "11-13", "11-14", "11-15", "11-16", "11-17", "11-18", "11-19", "11-20", "11-21", "11-22", "11-23", "11-24", "11-25", "11-26", "11-27", "11-28", "11-29", "11-30"]
    y-axis "%"
    line [0, 0, 0, 0.02, 0.05, 0.05, 0.11, 0.1, 0.11, 0.11, 0.11, -4.05, -3.97, -3.95, -3.89, -3.88, -3.74, -3.57, -3.43, -3.43, -3.43, -3.32, -3.29, -2.79, -2.76, -2.73, -2.74, -2.74, -2.74]
```

```mermaid
xychart-beta
    title "Temps cumulé depuis 7.0.0 (%)"
    x-axis ["11-02", "11-03", "11-04", "11-05", "11-06", "11-07", "11-08", "11-09", "11-10", "11-11", "11-12", "11-13", "11-14", "11-15", "11-16", "11-17", "11-18", "11-19", "11-20", "11-21", "11-22", "11-23", "11-24", "11-25", "11-26", "11-27", "11-28", "11-29", "11-30"]
    y-axis "%"
    line [-0.32, -0.32, -0.32, -0.14, -0.88, -0.91, -2.65, -3.7, -3.71, -5.06, -5.06, -0.32, -1.06, -1.45, -3.3, -3.59, -4.84, -3.02, 0.35, 1.27, -0.29, -1.89, -0.01, 0.96, -2.06, -1.91, -2.81, -3.66, -3.8]
```

| Projet | Ref | Mémoire cumulée | Temps cumulé | Étapes |
|---|---|---|---|---|
| amphp-amp | `73c38b323f` | +1.1 % | -23.1 % | 244 |
| doctrine-orm | `4487f85040` | -6.4 % | -19.8 % | 244 |
| drupal | `2d587c5351` | -3.6 % | -13.4 % | 242 |
| guzzle-promises | `094d0ec418` | +0.2 % | -0.7 % | 244 |
| laravel | `1449bf2410` | -1.6 % | -20.1 % | 242 |
| monolog | `d7059e4c69` | -3.7 % | -6.7 % | 244 |
| php-parser | `9e33da9553` | -2.3 % | +14.1 % | 242 |
| phpunit | `4821376960` | -3.5 % | +23.6 % | 244 |
| psl | `f537759b58` | -1.9 % | +5.5 % | 242 |
| symfony | `bf87b9fa8f` | -7.7 % | -8.0 % | 235 |
| tempest | `8fe1705c91` | +0.1 % | +3.5 % | 242 |
| webmozarts-assert | `8a163706bb` | +4.2 % | -26.0 % | 244 |
| wordpress | `97382397b2` | -10.2 % | +35.8 % | 242 |

## Spans

Mesure directe d’un intervalle, comparée à la somme des étapes mesurées dedans. Un écart au-delà de 1 % (mémoire) ou 5 % (temps) fait mesurer en priorité ses étapes non mesurées.

| Base → head | Étapes | Mémoire (span / étapes) | Temps (span / étapes) | Non mesurées | Run |
|---|---|---|---|---|---|
| [`201dea0fc5`](https://github.com/vimeo/psalm/commit/201dea0fc5863859871c0d46f86e0e9e167974d8) → [`c55cedc048`](https://github.com/vimeo/psalm/commit/c55cedc048aa9f2e8add0a6e4fd2754265f2837c) | 149 | +0.8 % / +0.1 % | +5.9 % / -0.1 % | 124 | [run](https://github.com/orklah/psalm/actions/runs/46378484078) |
| [`201dea0fc5`](https://github.com/vimeo/psalm/commit/201dea0fc5863859871c0d46f86e0e9e167974d8) → [`c55cedc048`](https://github.com/vimeo/psalm/commit/c55cedc048aa9f2e8add0a6e4fd2754265f2837c) | 149 | -0.1 % / +0.1 % | +4.8 % / -0.1 % | 124 | [run](https://github.com/orklah/psalm/actions/runs/46377730867) |
| [`11ded6cb8d`](https://github.com/vimeo/psalm/commit/11ded6cb8dae91ced2889895a9ae4231ec178cc2) → [`9028ade768`](https://github.com/vimeo/psalm/commit/9028ade7688169cce5acae0489a9caa3fbe1c45c) | 2 | +0.1 % / +0.0 % | +0.0 % / +0.0 % | 2 | [run](https://github.com/orklah/psalm/actions/runs/46376931009) |
| [`11ded6cb8d`](https://github.com/vimeo/psalm/commit/11ded6cb8dae91ced2889895a9ae4231ec178cc2) → [`9028ade768`](https://github.com/vimeo/psalm/commit/9028ade7688169cce5acae0489a9caa3fbe1c45c) | 2 | +0.1 % / +0.0 % | +0.5 % / +0.0 % | 2 | [run](https://github.com/orklah/psalm/actions/runs/46376157873) |
| [`950f674bec`](https://github.com/vimeo/psalm/commit/950f674becb4d3e8d6165bd01a6c066d597b4747) → [`11ded6cb8d`](https://github.com/vimeo/psalm/commit/11ded6cb8dae91ced2889895a9ae4231ec178cc2) | 68 | -6.9 % / +0.0 % | -9.1 % / +1.1 % | 52 | [run](https://github.com/orklah/psalm/actions/runs/46375412015) |
| [`950f674bec`](https://github.com/vimeo/psalm/commit/950f674becb4d3e8d6165bd01a6c066d597b4747) → [`11ded6cb8d`](https://github.com/vimeo/psalm/commit/11ded6cb8dae91ced2889895a9ae4231ec178cc2) | 68 | -6.9 % / +0.0 % | -8.6 % / +1.1 % | 52 | [run](https://github.com/orklah/psalm/actions/runs/46374638111) |
| [`9e0d0f88bc`](https://github.com/vimeo/psalm/commit/9e0d0f88bc0a4233357a9aeb4b32da060644e196) → [`854cda3591`](https://github.com/vimeo/psalm/commit/854cda359122cfbbb2851e1151595d3bf8706ab1) | 86 | +0.6 % / +0.2 % | +2.6 % / +2.0 % | 65 | [run](https://github.com/orklah/psalm/actions/runs/46373984905) |
| [`9e0d0f88bc`](https://github.com/vimeo/psalm/commit/9e0d0f88bc0a4233357a9aeb4b32da060644e196) → [`854cda3591`](https://github.com/vimeo/psalm/commit/854cda359122cfbbb2851e1151595d3bf8706ab1) | 86 | +0.6 % / +0.2 % | +3.3 % / +2.0 % | 65 | [run](https://github.com/orklah/psalm/actions/runs/46373201847) |
| [`42482e049d`](https://github.com/vimeo/psalm/commit/42482e049dd4d18476529bc0333528fd970c98bc) → [`4b13e50d24`](https://github.com/vimeo/psalm/commit/4b13e50d247647ce1fb4db6da00965636f7e0dec) | 8 | +0.5 % / +0.0 % | +1.7 % / +0.0 % | 7 | [run](https://github.com/orklah/psalm/actions/runs/46366676959) |
| [`4469b8569d`](https://github.com/vimeo/psalm/commit/4469b8569d7ecf713b034da6bc71583e7781fa6e) → [`19e31003a1`](https://github.com/vimeo/psalm/commit/19e31003a14ba1c117286e522f1fc095750b88e6) | 64 | +0.1 % / +0.0 % | +0.7 % / -0.9 % | 50 | [run](https://github.com/orklah/psalm/actions/runs/46364795564) |
| [`d5a5596080`](https://github.com/vimeo/psalm/commit/d5a5596080751f0d94e748491362879e23056a7e) → [`b36a22dc3d`](https://github.com/vimeo/psalm/commit/b36a22dc3dcae086078a0e53d4fd237f9aeaf52a) | 64 | +0.2 % / +0.0 % | +1.3 % / -0.8 % | 49 | [run](https://github.com/orklah/psalm/actions/runs/46362736850) |
| [`dd5ef7f5bb`](https://github.com/vimeo/psalm/commit/dd5ef7f5bb2ddabbebf7a7e2a5c506c08c5f4325) → [`d20aa0f408`](https://github.com/vimeo/psalm/commit/d20aa0f40831f0d470a10205d83c409d9e5bbe5b) | 8 | +0.1 % / +0.0 % | -0.0 % / +0.0 % | 8 | [run](https://github.com/orklah/psalm/actions/runs/46357402597) |
| [`177a64989e`](https://github.com/vimeo/psalm/commit/177a64989e46de4434da1eb6492178d75e70fa83) → [`f1521c1712`](https://github.com/vimeo/psalm/commit/f1521c1712fe068239c2159202df66d3c8e0d628) | 32 | +0.8 % / +0.1 % | +1.1 % / -0.5 % | 26 | [run](https://github.com/orklah/psalm/actions/runs/46354070787) |
| [`c2994e8cb1`](https://github.com/vimeo/psalm/commit/c2994e8cb18ad2ed532d72e4b95eb969639d5af3) → [`b72246d45c`](https://github.com/vimeo/psalm/commit/b72246d45c0cd26746728f4dfe8737650f10177a) | 32 | +0.1 % / +0.0 % | +0.9 % / -0.4 % | 24 | [run](https://github.com/orklah/psalm/actions/runs/46347951995) |
| [`c216732b91`](https://github.com/vimeo/psalm/commit/c216732b918c01d278ddd7102aba8ead89fcf73e) → [`0f412b3bb6`](https://github.com/vimeo/psalm/commit/0f412b3bb6f8c05b70d030acbd244b16ee295d95) | 8 | +0.0 % / +0.0 % | -0.2 % / -0.1 % | 6 | [run](https://github.com/orklah/psalm/actions/runs/46346347070) |
| [`e168f45c70`](https://github.com/vimeo/psalm/commit/e168f45c7009328add6823f3909019ffb2346a5e) → [`60790a1e2f`](https://github.com/vimeo/psalm/commit/60790a1e2fbceed13d75fb1035713493d4c235f1) | 32 | +0.1 % / +0.0 % | -0.7 % / -1.6 % | 23 | [run](https://github.com/orklah/psalm/actions/runs/46337758584) |
| [`ca4690d7b1`](https://github.com/vimeo/psalm/commit/ca4690d7b17c1c0615128076a03c720db3900cc9) → [`ee00cd0dbf`](https://github.com/vimeo/psalm/commit/ee00cd0dbf8a6a8c3efe255905dedea41c692822) | 8 | +0.0 % / +0.0 % | -0.6 % / -0.1 % | 4 | [run](https://github.com/orklah/psalm/actions/runs/46334306976) |
| [`2cdbeb0d89`](https://github.com/vimeo/psalm/commit/2cdbeb0d89db0620230647ac572843e8872f3376) → [`9d51050938`](https://github.com/vimeo/psalm/commit/9d51050938c73b2b85c423c733f8f7b195dd3619) | 64 | -3.7 % / +0.1 % | -3.7 % / +3.8 % | 44 | [run](https://github.com/orklah/psalm/actions/runs/46333236104) |
| [`618ca49c75`](https://github.com/vimeo/psalm/commit/618ca49c75d3fd828e58ee76f166329bb56794e7) → [`8759576d30`](https://github.com/vimeo/psalm/commit/8759576d3068902973351d3c42b6790f54bdacc5) | 1445 | -12.0 % / -2.7 % | +14.0 % / -2.5 % | 1145 | [run](https://github.com/orklah/psalm/actions/runs/46321146118) |
| [`4c4e41bbab`](https://github.com/vimeo/psalm/commit/4c4e41bbabe3b9936f36b754e70f4846720e7ef7) → [`56df982306`](https://github.com/vimeo/psalm/commit/56df982306138c4faee63ef656a1efab08ea9472) | 32 | +0.0 % / +0.0 % | +0.6 % / +1.2 % | 24 | [run](https://github.com/orklah/psalm/actions/runs/46312432052) |

## Plus fortes hausses de mémoire

| Étape | Date | Sujet | Mémoire | Temps | Pire projet (mémoire) | Mesures |
|---|---|---|---|---|---|---|
| [#13539](https://github.com/vimeo/psalm/pull/13539) | 2026-11-25 | [7.x] Report taint flows after the resolution's fixed point: resoluti… | +0.5 % | -0.1 % | drupal +2.9 % | [1](https://github.com/orklah/psalm/actions/runs/46203573357) [2](https://github.com/orklah/psalm/actions/runs/46203973505) |
| [#14177](https://github.com/vimeo/psalm/pull/14177) | 2026-11-19 | Read a dynamic property as what the object holds under its name | +0.1 % | +0.4 % | laravel +1.1 % | [1](https://github.com/orklah/psalm/actions/runs/46349024820) |
| [#13112](https://github.com/vimeo/psalm/pull/13112) | 2026-11-18 | fix(taint): link the arguments after the first one a variadic collect… | +0.1 % | -0.1 % | drupal +0.4 % | [1](https://github.com/orklah/psalm/actions/runs/46367331492) |
| [#14400](https://github.com/vimeo/psalm/pull/14400) | 2026-11-20 | Report escaped values placed where their escaping doesn't protect them | +0.1 % | +3.2 % | webmozarts-assert +0.4 % | [1](https://github.com/orklah/psalm/actions/runs/46338717844) [2](https://github.com/orklah/psalm/actions/runs/46369189075) [3](https://github.com/orklah/psalm/actions/runs/46370038690) |
| [#14234](https://github.com/vimeo/psalm/pull/14234) | 2026-11-23 | Report the functions and classes of extensions composer.json doesn't … | +0.1 % | +0.2 % | amphp-amp +0.8 % | [1](https://github.com/orklah/psalm/actions/runs/46290536781) |
| [#14194](https://github.com/vimeo/psalm/pull/14194) | 2026-11-19 | Keep the arrays holding an item bound by reference in sync | +0.1 % | +0.5 % | wordpress +1.1 % | [1](https://github.com/orklah/psalm/actions/runs/46301888909) |
| [#13746](https://github.com/vimeo/psalm/pull/13746) | 2026-11-14 | Inherit the parent's @var type for a redeclared property without one | +0.1 % | -1.4 % | webmozarts-assert +0.2 % | [1](https://github.com/orklah/psalm/actions/runs/46252028674) |
| [`e765869f71`](https://github.com/vimeo/psalm/commit/e765869f71f6874c51aa7c8f77c797dfc8632602) | 2026-11-25 | Merge remote-tracking branch 'origin/6.x' | +0.1 % | +0.1 % | guzzle-promises +0.3 % | [1](https://github.com/orklah/psalm/actions/runs/46303467819) |
| [#15129](https://github.com/vimeo/psalm/pull/15129) | 2026-11-26 | Keep the taints of a value narrowed to a union with a scalar part | +0.0 % | -0.3 % | symfony +0.2 % | [1](https://github.com/orklah/psalm/actions/runs/46299178985) |
| [#12753](https://github.com/vimeo/psalm/pull/12753) | 2026-11-08 | parent::/self::/static:: calls of a method returning $this return $th… | +0.0 % | +0.0 % | phpunit +0.1 % | [1](https://github.com/orklah/psalm/actions/runs/46331518305) |
| [#14283](https://github.com/vimeo/psalm/pull/14283) | 2026-11-20 | Keep references bound in a loop or branch after it | +0.0 % | -0.3 % | drupal +0.6 % | [1](https://github.com/orklah/psalm/actions/runs/46292177000) |
| [#13911](https://github.com/vimeo/psalm/pull/13911) | 2026-11-16 | Analyse property hook bodies | +0.0 % | -0.6 % | tempest +0.3 % | [1](https://github.com/orklah/psalm/actions/runs/46253307713) |
| [#13309](https://github.com/vimeo/psalm/pull/13309) | 2026-11-06 | Add zstd cache compression with a dictionary for the consolidated cac… | +0.0 % | -0.5 % | webmozarts-assert +0.3 % | [1](https://github.com/orklah/psalm/actions/runs/46327341300) |
| [#13939](https://github.com/vimeo/psalm/pull/13939) | 2026-11-16 | Add markAllNonInternalCodeAsApi for libraries, and make the code a pr… | +0.0 % | -0.1 % | webmozarts-assert +0.3 % | [1](https://github.com/orklah/psalm/actions/runs/46339406678) |
| [#14521](https://github.com/vimeo/psalm/pull/14521) | 2026-11-24 | fix(stubs): urlencode() and rawurlencode() of a non-empty-string are … | +0.0 % | -0.3 % | guzzle-promises +0.1 % | [1](https://github.com/orklah/psalm/actions/runs/46313010889) |

## Plus fortes baisses de mémoire

| Étape | Date | Sujet | Mémoire | Temps | Pire projet (mémoire) | Mesures |
|---|---|---|---|---|---|---|
| [#13536](https://github.com/vimeo/psalm/pull/13536) | 2026-11-13 | [7.x] Keep taint graph nodes as compact rows: worker results ~600 MB … | -4.2 % | +4.2 % | webmozarts-assert +1.2 % | [1](https://github.com/orklah/psalm/actions/runs/46199173542) [2](https://github.com/orklah/psalm/actions/runs/46199587894) [3](https://github.com/orklah/psalm/actions/runs/46217627295) |
| [#14979](https://github.com/vimeo/psalm/pull/14979) | 2026-11-25 | fix(taint): an unpacked element no longer taints the parameter of ano… | -0.1 % | +0.2 % | psl +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46279923400) |
| [#13651](https://github.com/vimeo/psalm/pull/13651) | 2026-11-19 | Report a sink of a variadic parameter once for an argument after its … | -0.1 % | -0.0 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46329465177) |
| [`fa80ab542b`](https://github.com/vimeo/psalm/commit/fa80ab542b28cb269a9bda6b3f48f1af4e8f49d5) | 2026-11-25 | Update the files composer build generates | -0.0 % | +0.3 % | doctrine-orm +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46231574514) |
| [`6f56332ec9`](https://github.com/vimeo/psalm/commit/6f56332ec9761080b9c17aee40badde56e4d5727) | 2026-11-26 | Skip the narrowed-variable check for variables that don't mention it … | -0.0 % | -1.3 % | guzzle-promises +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46351347267) |
| [#12547](https://github.com/vimeo/psalm/pull/12547) | 2026-11-13 | Fix: method with an unknown parameter class is analysed when its file… | -0.0 % | +0.5 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46216517854) |
| [#15215](https://github.com/vimeo/psalm/pull/15215) | 2026-11-27 | Keep static intersections bound to their receiver | -0.0 % | -1.4 % | phpunit +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46296378681) |
| [#15424](https://github.com/vimeo/psalm/pull/15424) | 2026-11-29 | fix(reconciler): an optional object shape property may stay unset aft… | -0.0 % | -0.4 % | php-parser +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46324404102) |
| [#14593](https://github.com/vimeo/psalm/pull/14593) | 2026-11-24 | fix(constants): a class constant fetched on a variable of several cla… | -0.0 % | -0.5 % | tempest +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46255370560) |
| [#13435](https://github.com/vimeo/psalm/pull/13435) | 2026-11-20 | fix(call): the out type of a by-ref param reads the templates bound b… | -0.0 % | -0.1 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46325466865) |
| [#15327](https://github.com/vimeo/psalm/pull/15327) | 2026-11-28 | Only look for isset-guarded properties when the constructor returns e… | -0.0 % | -0.2 % | tempest +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46198778455) |
| [#13300](https://github.com/vimeo/psalm/pull/13300) | 2026-11-09 | fix(enums): value-of<> of a constant of an enum resolves the constant | -0.0 % | -0.3 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46380045928) |
| [#15092](https://github.com/vimeo/psalm/pull/15092) | 2026-11-26 | Type DOCUMENT_ROOT, SCRIPT_FILENAME and PATH_TRANSLATED in $_SERVER a… | -0.0 % | -0.1 % | symfony +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46346899663) |
| [`1a5cfe993f`](https://github.com/vimeo/psalm/commit/1a5cfe993f8cb566807633682812463c4c73ac50) | 2026-11-30 | Refresh the CI test times | -0.0 % | -0.1 % | tempest +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46349597452) |
| [#15436](https://github.com/vimeo/psalm/pull/15436) | 2026-11-29 | fix(arrays): a write to an array shape in a union with an object upda… | -0.0 % | -0.3 % | wordpress +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46323466143) |

## Plus fortes hausses de temps

| Étape | Date | Sujet | Mémoire | Temps | Pire projet (mémoire) | Mesures |
|---|---|---|---|---|---|---|
| [#13536](https://github.com/vimeo/psalm/pull/13536) | 2026-11-13 | [7.x] Keep taint graph nodes as compact rows: worker results ~600 MB … | -4.2 % | +4.2 % | webmozarts-assert +1.2 % | [1](https://github.com/orklah/psalm/actions/runs/46199173542) [2](https://github.com/orklah/psalm/actions/runs/46199587894) [3](https://github.com/orklah/psalm/actions/runs/46217627295) |
| [#14400](https://github.com/vimeo/psalm/pull/14400) | 2026-11-20 | Report escaped values placed where their escaping doesn't protect them | +0.1 % | +3.2 % | webmozarts-assert +0.4 % | [1](https://github.com/orklah/psalm/actions/runs/46338717844) [2](https://github.com/orklah/psalm/actions/runs/46369189075) [3](https://github.com/orklah/psalm/actions/runs/46370038690) |
| [#14994](https://github.com/vimeo/psalm/pull/14994) | 2026-11-25 | Fix the template a class-string<T>\|T parameter binds from a class str… | +0.0 % | +1.5 % | doctrine-orm +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46280881331) |
| [#14167](https://github.com/vimeo/psalm/pull/14167) | 2026-11-19 | Forget the memoized results of the methods of an object when one of i… | +0.0 % | +1.2 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46315125456) |
| [#14456](https://github.com/vimeo/psalm/pull/14456) | 2026-11-24 | fix(loops): a break that forgot a narrowed property or offset forgets… | +0.0 % | +1.0 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46236174273) |
| [#12827](https://github.com/vimeo/psalm/pull/12827) | 2026-11-08 | fix(properties): a property typed with an imported alias is invariant… | +0.0 % | +0.8 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46260287447) |
| [#15235](https://github.com/vimeo/psalm/pull/15235) | 2026-11-29 | Read more PHPDoc forms (constant masks with *, self:: and static:: in… | +0.0 % | +0.8 % | php-parser +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46213814152) |
| [#13191](https://github.com/vimeo/psalm/pull/13191) | 2026-11-14 | fix(call): do not crash on a method call on a variable typed with an … | +0.0 % | +0.7 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46282050227) |
| [#14041](https://github.com/vimeo/psalm/pull/14041) | 2026-11-17 | Narrow key-of<T> and value-of<T> through type checks instead of repor… | +0.0 % | +0.6 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46383291637) |
| [#14425](https://github.com/vimeo/psalm/pull/14425) | 2026-11-22 | fix(combiner): a non-empty array and a Traversable are not combined i… | +0.0 % | +0.6 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46364099378) |
| [#13950](https://github.com/vimeo/psalm/pull/13950) | 2026-11-16 | Narrow loop counters with the exit condition and inc/dec conditions | +0.0 % | +0.6 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46362209314) |
| [#13703](https://github.com/vimeo/psalm/pull/13703) | 2026-11-14 | fix(properties): a class extending a universal object crate keeps the… | +0.0 % | +0.6 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46353463682) |
| [#14307](https://github.com/vimeo/psalm/pull/14307) | 2026-11-20 | Share the integer comparison narrowing of the two simple reconcilers | -0.0 % | +0.5 % | psl +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46234896830) |
| [#13665](https://github.com/vimeo/psalm/pull/13665) | 2026-11-13 | Honour FORCE_COLOR and share color detection across CLIs | +0.0 % | +0.5 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46275934768) |
| [#14824](https://github.com/vimeo/psalm/pull/14824) | 2026-11-24 | Report MixedArrayAccess when a non-empty offset check is stored in a … | +0.0 % | +0.5 % | phpunit +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46222439503) |

## Dernières mesures

| Date (UTC) | Type | Base → head | Mémoire | Temps | Verdict | Run |
|---|---|---|---|---|---|---|
| 2026-11-30 08:46:41 | step (inside an unexplained span) | [`2d8a48d161`](https://github.com/vimeo/psalm/commit/2d8a48d1611508108eaa653ef599010da65eff3f) → [`9f59bbca27`](https://github.com/vimeo/psalm/commit/9f59bbca27c81f74e697fa328e65a32b89f6aa74) | +0.0 % | -0.3 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46384002556) |
| 2026-11-30 08:42:25 | step (inside an unexplained span) | [`8575295066`](https://github.com/vimeo/psalm/commit/8575295066cd13d117b2b3489b4de8c393294f99) → [`2caf523383`](https://github.com/vimeo/psalm/commit/2caf523383e6994293172c101c17b405638c5e7f) | +0.0 % | +0.6 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46383291637) |
| 2026-11-30 08:37:23 | step (random unmeasured step) | [`c1dbcaa8b6`](https://github.com/vimeo/psalm/commit/c1dbcaa8b6aca41fe31644f878579638137d4e94) → [`acef47d4a8`](https://github.com/vimeo/psalm/commit/acef47d4a8eeb157edb26c2421a8909388c9c8a3) | -0.0 % | -0.2 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46382404206) |
| 2026-11-30 08:31:08 | step (inside an unexplained span) | [`e141f40d40`](https://github.com/vimeo/psalm/commit/e141f40d40d27ace40387afa8b276006ec11d9ff) → [`790dd4c58b`](https://github.com/vimeo/psalm/commit/790dd4c58bbb4bea2fabc283da11087279dfcbd7) | +0.0 % | -0.5 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46381471795) |
| 2026-11-30 08:24:45 | step (random unmeasured step) | [`f8bb22ab63`](https://github.com/vimeo/psalm/commit/f8bb22ab6334fde4140c535fd669f6ace56e01ee) → [`e701907575`](https://github.com/vimeo/psalm/commit/e7019075751cbb5c90068fc3518adaf7b13bafa0) | +0.0 % | -0.0 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46380687343) |
| 2026-11-30 08:19:20 | step (inside an unexplained span) | [`637a960b6f`](https://github.com/vimeo/psalm/commit/637a960b6f08faa5c3dd1fa23162e00fc4a1093c) → [`3cbea10dce`](https://github.com/vimeo/psalm/commit/3cbea10dcec8f53b81f92777a7a266ef5f8a40a3) | -0.0 % | -0.3 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46380045928) |
| 2026-11-30 08:14:52 | step (random unmeasured step) | [`42e7fe54d2`](https://github.com/vimeo/psalm/commit/42e7fe54d25310219b4dfe8a9805e16e1cc2537b) → [`0b24c95192`](https://github.com/vimeo/psalm/commit/0b24c95192047b9b41c7149aaaa48000c9e16d44) | -0.0 % | +0.1 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46379343202) |
| 2026-11-30 08:09:54 | queued (wordpress span after #14653 -> 23/11) | [`201dea0fc5`](https://github.com/vimeo/psalm/commit/201dea0fc5863859871c0d46f86e0e9e167974d8) → [`c55cedc048`](https://github.com/vimeo/psalm/commit/c55cedc048aa9f2e8add0a6e4fd2754265f2837c) | +0.8 % | +5.9 % | warn | [run](https://github.com/orklah/psalm/actions/runs/46378484078) |
| 2026-11-30 08:03:28 | queued (wordpress span after #14653 -> 23/11) | [`201dea0fc5`](https://github.com/vimeo/psalm/commit/201dea0fc5863859871c0d46f86e0e9e167974d8) → [`c55cedc048`](https://github.com/vimeo/psalm/commit/c55cedc048aa9f2e8add0a6e4fd2754265f2837c) | -0.1 % | +4.8 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46377730867) |
| 2026-11-30 07:57:36 | queued (wordpress span 21/11 -> before #14653) | [`11ded6cb8d`](https://github.com/vimeo/psalm/commit/11ded6cb8dae91ced2889895a9ae4231ec178cc2) → [`9028ade768`](https://github.com/vimeo/psalm/commit/9028ade7688169cce5acae0489a9caa3fbe1c45c) | +0.1 % | +0.0 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46376931009) |
| 2026-11-30 07:51:12 | queued (wordpress span 21/11 -> before #14653) | [`11ded6cb8d`](https://github.com/vimeo/psalm/commit/11ded6cb8dae91ced2889895a9ae4231ec178cc2) → [`9028ade768`](https://github.com/vimeo/psalm/commit/9028ade7688169cce5acae0489a9caa3fbe1c45c) | +0.1 % | +0.5 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46376157873) |
| 2026-11-30 07:45:13 | queued (wordpress span after #14400 -> 21/11) | [`950f674bec`](https://github.com/vimeo/psalm/commit/950f674becb4d3e8d6165bd01a6c066d597b4747) → [`11ded6cb8d`](https://github.com/vimeo/psalm/commit/11ded6cb8dae91ced2889895a9ae4231ec178cc2) | -6.9 % | -9.1 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46375412015) |
| 2026-11-30 07:39:27 | queued (wordpress span after #14400 -> 21/11) | [`950f674bec`](https://github.com/vimeo/psalm/commit/950f674becb4d3e8d6165bd01a6c066d597b4747) → [`11ded6cb8d`](https://github.com/vimeo/psalm/commit/11ded6cb8dae91ced2889895a9ae4231ec178cc2) | -6.9 % | -8.6 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46374638111) |
| 2026-11-30 07:33:25 | queued (wordpress span 18/11 -> before #14400) | [`9e0d0f88bc`](https://github.com/vimeo/psalm/commit/9e0d0f88bc0a4233357a9aeb4b32da060644e196) → [`854cda3591`](https://github.com/vimeo/psalm/commit/854cda359122cfbbb2851e1151595d3bf8706ab1) | +0.6 % | +2.6 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46373984905) |
| 2026-11-30 07:28:26 | queued (wordpress span 18/11 -> before #14400) | [`9e0d0f88bc`](https://github.com/vimeo/psalm/commit/9e0d0f88bc0a4233357a9aeb4b32da060644e196) → [`854cda3591`](https://github.com/vimeo/psalm/commit/854cda359122cfbbb2851e1151595d3bf8706ab1) | +0.6 % | +3.3 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46373201847) |
| 2026-11-30 07:22:16 | queued (wordpress -33% #14653) | [`9028ade768`](https://github.com/vimeo/psalm/commit/9028ade7688169cce5acae0489a9caa3fbe1c45c) → [`201dea0fc5`](https://github.com/vimeo/psalm/commit/201dea0fc5863859871c0d46f86e0e9e167974d8) | +0.0 % | -2.7 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46372236088) |
| 2026-11-30 07:14:42 | queued (wordpress -33% #14653) | [`9028ade768`](https://github.com/vimeo/psalm/commit/9028ade7688169cce5acae0489a9caa3fbe1c45c) → [`201dea0fc5`](https://github.com/vimeo/psalm/commit/201dea0fc5863859871c0d46f86e0e9e167974d8) | +0.0 % | -3.3 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46371230782) |
| 2026-11-30 07:06:30 | queued (wordpress +49% #14400) | [`854cda3591`](https://github.com/vimeo/psalm/commit/854cda359122cfbbb2851e1151595d3bf8706ab1) → [`950f674bec`](https://github.com/vimeo/psalm/commit/950f674becb4d3e8d6165bd01a6c066d597b4747) | +0.1 % | +3.3 % | warn | [run](https://github.com/orklah/psalm/actions/runs/46370038690) |
| 2026-11-30 06:57:02 | queued (wordpress +49% #14400) | [`854cda3591`](https://github.com/vimeo/psalm/commit/854cda359122cfbbb2851e1151595d3bf8706ab1) → [`950f674bec`](https://github.com/vimeo/psalm/commit/950f674becb4d3e8d6165bd01a6c066d597b4747) | +0.1 % | +3.1 % | warn | [run](https://github.com/orklah/psalm/actions/runs/46369189075) |
| 2026-11-30 06:50:05 | step (inside an unexplained span) | [`4109a54a9f`](https://github.com/vimeo/psalm/commit/4109a54a9feb531c5d4d40053a10e0fd3fe83efe) → [`852300d3e0`](https://github.com/vimeo/psalm/commit/852300d3e07a3dddcb15a3d77a8593a17579bc09) | +0.0 % | +0.2 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46368492254) |

<!-- generated:end -->
