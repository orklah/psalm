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

_Mis à jour le 2026-11-30 05:44 UTC — 317 mesures, 229/1389 étapes pertinentes mesurées (1451 étapes depuis `7.0.0`, jusqu’à [`1a5cfe993f`](https://github.com/vimeo/psalm/commit/1a5cfe993f8cb566807633682812463c4c73ac50))._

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
    line [0, 0, 0, 0.02, 0.05, 0.05, 0.1, 0.11, 0.11, 0.11, 0.11, -4.05, -3.98, -3.95, -3.9, -3.89, -3.87, -3.69, -3.55, -3.55, -3.55, -3.45, -3.42, -2.92, -2.89, -2.87, -2.87, -2.87, -2.87]
```

```mermaid
xychart-beta
    title "Temps cumulé depuis 7.0.0 (%)"
    x-axis ["11-02", "11-03", "11-04", "11-05", "11-06", "11-07", "11-08", "11-09", "11-10", "11-11", "11-12", "11-13", "11-14", "11-15", "11-16", "11-17", "11-18", "11-19", "11-20", "11-21", "11-22", "11-23", "11-24", "11-25", "11-26", "11-27", "11-28", "11-29", "11-30"]
    y-axis "%"
    line [-0.32, -0.32, -0.32, -0.14, -0.88, -0.91, -2.62, -3.05, -3.05, -4.41, -4.41, 0.37, -0.3, -0.7, -2.77, -3.68, -4.46, -2.63, 0.86, 1.78, -0.54, -2.03, -0.08, 0.9, -1.97, -1.81, -2.72, -3.57, -3.71]
```

| Projet | Ref | Mémoire cumulée | Temps cumulé | Étapes |
|---|---|---|---|---|
| amphp-amp | `73c38b323f` | +1.0 % | -26.7 % | 229 |
| doctrine-orm | `4487f85040` | -6.5 % | -20.1 % | 229 |
| drupal | `2d587c5351` | -4.0 % | -10.8 % | 227 |
| guzzle-promises | `094d0ec418` | +0.1 % | -5.7 % | 229 |
| laravel | `1449bf2410` | -1.8 % | -17.1 % | 227 |
| monolog | `d7059e4c69` | -3.8 % | -4.4 % | 229 |
| php-parser | `9e33da9553` | -2.4 % | +11.3 % | 227 |
| phpunit | `4821376960` | -3.5 % | +4.3 % | 229 |
| psl | `f537759b58` | -1.9 % | +2.6 % | 227 |
| symfony | `bf87b9fa8f` | -8.1 % | -7.7 % | 220 |
| tempest | `8fe1705c91` | -0.0 % | +3.3 % | 227 |
| webmozarts-assert | `8a163706bb` | +4.1 % | -7.4 % | 229 |
| wordpress | `97382397b2` | -10.3 % | +39.0 % | 227 |

## Spans

Mesure directe d’un intervalle, comparée à la somme des étapes mesurées dedans. Un écart au-delà de 1 % (mémoire) ou 5 % (temps) fait mesurer en priorité ses étapes non mesurées.

| Base → head | Étapes | Mémoire (span / étapes) | Temps (span / étapes) | Non mesurées | Run |
|---|---|---|---|---|---|
| [`dd5ef7f5bb`](https://github.com/vimeo/psalm/commit/dd5ef7f5bb2ddabbebf7a7e2a5c506c08c5f4325) → [`d20aa0f408`](https://github.com/vimeo/psalm/commit/d20aa0f40831f0d470a10205d83c409d9e5bbe5b) | 8 | +0.1 % / +0.0 % | -0.0 % / +0.0 % | 8 | [run](https://github.com/orklah/psalm/actions/runs/46357402597) |
| [`177a64989e`](https://github.com/vimeo/psalm/commit/177a64989e46de4434da1eb6492178d75e70fa83) → [`f1521c1712`](https://github.com/vimeo/psalm/commit/f1521c1712fe068239c2159202df66d3c8e0d628) | 32 | +0.8 % / +0.1 % | +1.1 % / -0.5 % | 26 | [run](https://github.com/orklah/psalm/actions/runs/46354070787) |
| [`c2994e8cb1`](https://github.com/vimeo/psalm/commit/c2994e8cb18ad2ed532d72e4b95eb969639d5af3) → [`b72246d45c`](https://github.com/vimeo/psalm/commit/b72246d45c0cd26746728f4dfe8737650f10177a) | 32 | +0.1 % / +0.0 % | +0.9 % / -0.3 % | 25 | [run](https://github.com/orklah/psalm/actions/runs/46347951995) |
| [`c216732b91`](https://github.com/vimeo/psalm/commit/c216732b918c01d278ddd7102aba8ead89fcf73e) → [`0f412b3bb6`](https://github.com/vimeo/psalm/commit/0f412b3bb6f8c05b70d030acbd244b16ee295d95) | 8 | +0.0 % / +0.0 % | -0.2 % / -0.1 % | 6 | [run](https://github.com/orklah/psalm/actions/runs/46346347070) |
| [`e168f45c70`](https://github.com/vimeo/psalm/commit/e168f45c7009328add6823f3909019ffb2346a5e) → [`60790a1e2f`](https://github.com/vimeo/psalm/commit/60790a1e2fbceed13d75fb1035713493d4c235f1) | 32 | +0.1 % / +0.0 % | -0.7 % / -1.5 % | 24 | [run](https://github.com/orklah/psalm/actions/runs/46337758584) |
| [`ca4690d7b1`](https://github.com/vimeo/psalm/commit/ca4690d7b17c1c0615128076a03c720db3900cc9) → [`ee00cd0dbf`](https://github.com/vimeo/psalm/commit/ee00cd0dbf8a6a8c3efe255905dedea41c692822) | 8 | +0.0 % / +0.0 % | -0.6 % / -0.1 % | 4 | [run](https://github.com/orklah/psalm/actions/runs/46334306976) |
| [`2cdbeb0d89`](https://github.com/vimeo/psalm/commit/2cdbeb0d89db0620230647ac572843e8872f3376) → [`9d51050938`](https://github.com/vimeo/psalm/commit/9d51050938c73b2b85c423c733f8f7b195dd3619) | 64 | -3.7 % / +0.1 % | -3.7 % / +4.0 % | 44 | [run](https://github.com/orklah/psalm/actions/runs/46333236104) |
| [`618ca49c75`](https://github.com/vimeo/psalm/commit/618ca49c75d3fd828e58ee76f166329bb56794e7) → [`8759576d30`](https://github.com/vimeo/psalm/commit/8759576d3068902973351d3c42b6790f54bdacc5) | 1445 | -12.0 % / -2.9 % | +14.0 % / -2.4 % | 1160 | [run](https://github.com/orklah/psalm/actions/runs/46321146118) |
| [`4c4e41bbab`](https://github.com/vimeo/psalm/commit/4c4e41bbabe3b9936f36b754e70f4846720e7ef7) → [`56df982306`](https://github.com/vimeo/psalm/commit/56df982306138c4faee63ef656a1efab08ea9472) | 32 | +0.0 % / +0.0 % | +0.6 % / +1.3 % | 25 | [run](https://github.com/orklah/psalm/actions/runs/46312432052) |
| [`ad5cc9153f`](https://github.com/vimeo/psalm/commit/ad5cc9153f7d1df00b133dec2c9a92984a5b439a) → [`2b8aa5e5f8`](https://github.com/vimeo/psalm/commit/2b8aa5e5f8503decadea478c41af511e35b97718) | 16 | -0.1 % / +0.0 % | +0.4 % / +0.8 % | 14 | [run](https://github.com/orklah/psalm/actions/runs/46311538691) |
| [`2cdbeb0d89`](https://github.com/vimeo/psalm/commit/2cdbeb0d89db0620230647ac572843e8872f3376) → [`bd8d0f3436`](https://github.com/vimeo/psalm/commit/bd8d0f3436d9a6aad6f67e110a863c22696a6412) | 32 | +0.0 % / +0.0 % | -0.4 % / +0.1 % | 27 | [run](https://github.com/orklah/psalm/actions/runs/46306596983) |
| [`0db54a1e4f`](https://github.com/vimeo/psalm/commit/0db54a1e4f7b3772eb3862d460e4b78d0cafdf0a) → [`c51febc2e1`](https://github.com/vimeo/psalm/commit/c51febc2e1bac2dc41852369994a87e86878d854) | 64 | +0.5 % / +0.0 % | +0.6 % / -1.9 % | 57 | [run](https://github.com/orklah/psalm/actions/runs/46298677545) |
| [`f25564bc9a`](https://github.com/vimeo/psalm/commit/f25564bc9a5dcd8b5ad39856699956bbe663ef32) → [`b5ea40db59`](https://github.com/vimeo/psalm/commit/b5ea40db593f3acc7a4a20cc1a9bd338ce3bd405) | 32 | +0.0 % / +0.0 % | +1.4 % / +0.3 % | 30 | [run](https://github.com/orklah/psalm/actions/runs/46295345099) |
| [`893a7e4e6e`](https://github.com/vimeo/psalm/commit/893a7e4e6ee7e7becc8d0332e97742a516e33d12) → [`52e2ad04da`](https://github.com/vimeo/psalm/commit/52e2ad04da2d7e4f67ddeebc9280ad330473db49) | 8 | +0.0 % / +0.0 % | -0.5 % / +0.0 % | 8 | [run](https://github.com/orklah/psalm/actions/runs/46288503161) |
| [`ea3311c81f`](https://github.com/vimeo/psalm/commit/ea3311c81f06ed392a961bed1f993c1b76f4c2fb) → [`d53f1ab4b0`](https://github.com/vimeo/psalm/commit/d53f1ab4b07fbbddc40f78c23b8b4e55e4ac3c7b) | 64 | +0.5 % / +0.1 % | +2.8 % / -1.3 % | 54 | [run](https://github.com/orklah/psalm/actions/runs/46284027733) |
| [`e808b65039`](https://github.com/vimeo/psalm/commit/e808b6503939450c0fe304483a57dfb7f6f308d9) → [`58c5732f3c`](https://github.com/vimeo/psalm/commit/58c5732f3c620aa5f496ee5cd486fd19e6294417) | 8 | -0.0 % / +0.0 % | -0.3 % / +0.4 % | 7 | [run](https://github.com/orklah/psalm/actions/runs/46280406776) |
| [`618ca49c75`](https://github.com/vimeo/psalm/commit/618ca49c75d3fd828e58ee76f166329bb56794e7) → [`f122213b0d`](https://github.com/vimeo/psalm/commit/f122213b0d88408dec37d084afa477ee00ad6da1) | 1442 | -12.0 % / -2.9 % | +15.7 % / -2.3 % | 1160 | [run](https://github.com/orklah/psalm/actions/runs/46277459224) |
| [`61aadf76ce`](https://github.com/vimeo/psalm/commit/61aadf76ce05b343a8b297ec4e066ae3e64e926d) → [`8cf98b0be6`](https://github.com/vimeo/psalm/commit/8cf98b0be6a3948c5d4b90e3debe06ad055b7d37) | 8 | +0.1 % / +0.0 % | -3.1 % / -3.2 % | 6 | [run](https://github.com/orklah/psalm/actions/runs/46262195992) |
| [`41ce4c3228`](https://github.com/vimeo/psalm/commit/41ce4c322864fb63239c6f26b3453ce6078bc491) → [`c7469147cd`](https://github.com/vimeo/psalm/commit/c7469147cde83f3e5b641c0b2d3fd9ff3379750f) | 8 | +0.0 % / -0.0 % | +0.3 % / -0.0 % | 5 | [run](https://github.com/orklah/psalm/actions/runs/46258939521) |
| [`618ca49c75`](https://github.com/vimeo/psalm/commit/618ca49c75d3fd828e58ee76f166329bb56794e7) → [`7457201d76`](https://github.com/vimeo/psalm/commit/7457201d769adaf7a25b1c05f7d03b9ee81ec72d) | 1436 | -12.0 % / -2.9 % | +15.7 % / -1.5 % | 1160 | [run](https://github.com/orklah/psalm/actions/runs/46257237326) |

## Plus fortes hausses de mémoire

| Étape | Date | Sujet | Mémoire | Temps | Pire projet (mémoire) | Mesures |
|---|---|---|---|---|---|---|
| [#13539](https://github.com/vimeo/psalm/pull/13539) | 2026-11-25 | [7.x] Report taint flows after the resolution's fixed point: resoluti… | +0.5 % | -0.1 % | drupal +2.9 % | [1](https://github.com/orklah/psalm/actions/runs/46203573357) [2](https://github.com/orklah/psalm/actions/runs/46203973505) |
| [#14177](https://github.com/vimeo/psalm/pull/14177) | 2026-11-19 | Read a dynamic property as what the object holds under its name | +0.1 % | +0.4 % | laravel +1.1 % | [1](https://github.com/orklah/psalm/actions/runs/46349024820) |
| [#14400](https://github.com/vimeo/psalm/pull/14400) | 2026-11-20 | Report escaped values placed where their escaping doesn't protect them | +0.1 % | +3.3 % | webmozarts-assert +0.4 % | [1](https://github.com/orklah/psalm/actions/runs/46338717844) |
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
| [#15156](https://github.com/vimeo/psalm/pull/15156) | 2026-11-27 | feat(types): keep a union of sealed array shapes apart | +0.0 % | +0.5 % | webmozarts-assert +0.1 % | [1](https://github.com/orklah/psalm/actions/runs/46301239398) |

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
| [#15092](https://github.com/vimeo/psalm/pull/15092) | 2026-11-26 | Type DOCUMENT_ROOT, SCRIPT_FILENAME and PATH_TRANSLATED in $_SERVER a… | -0.0 % | -0.1 % | symfony +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46346899663) |
| [`1a5cfe993f`](https://github.com/vimeo/psalm/commit/1a5cfe993f8cb566807633682812463c4c73ac50) | 2026-11-30 | Refresh the CI test times | -0.0 % | -0.1 % | tempest +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46349597452) |
| [#15436](https://github.com/vimeo/psalm/pull/15436) | 2026-11-29 | fix(arrays): a write to an array shape in a union with an object upda… | -0.0 % | -0.3 % | wordpress +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46323466143) |
| [#14143](https://github.com/vimeo/psalm/pull/14143) | 2026-11-18 | Remove code for PHP versions Psalm no longer runs on | -0.0 % | -0.6 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46318461216) |

## Plus fortes hausses de temps

| Étape | Date | Sujet | Mémoire | Temps | Pire projet (mémoire) | Mesures |
|---|---|---|---|---|---|---|
| [#13536](https://github.com/vimeo/psalm/pull/13536) | 2026-11-13 | [7.x] Keep taint graph nodes as compact rows: worker results ~600 MB … | -4.2 % | +4.2 % | webmozarts-assert +1.2 % | [1](https://github.com/orklah/psalm/actions/runs/46199173542) [2](https://github.com/orklah/psalm/actions/runs/46199587894) [3](https://github.com/orklah/psalm/actions/runs/46217627295) |
| [#14400](https://github.com/vimeo/psalm/pull/14400) | 2026-11-20 | Report escaped values placed where their escaping doesn't protect them | +0.1 % | +3.3 % | webmozarts-assert +0.4 % | [1](https://github.com/orklah/psalm/actions/runs/46338717844) |
| [#14994](https://github.com/vimeo/psalm/pull/14994) | 2026-11-25 | Fix the template a class-string<T>\|T parameter binds from a class str… | +0.0 % | +1.5 % | doctrine-orm +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46280881331) |
| [#14167](https://github.com/vimeo/psalm/pull/14167) | 2026-11-19 | Forget the memoized results of the methods of an object when one of i… | +0.0 % | +1.2 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46315125456) |
| [#14456](https://github.com/vimeo/psalm/pull/14456) | 2026-11-24 | fix(loops): a break that forgot a narrowed property or offset forgets… | +0.0 % | +1.0 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46236174273) |
| [#12827](https://github.com/vimeo/psalm/pull/12827) | 2026-11-08 | fix(properties): a property typed with an imported alias is invariant… | +0.0 % | +0.8 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46260287447) |
| [#15235](https://github.com/vimeo/psalm/pull/15235) | 2026-11-29 | Read more PHPDoc forms (constant masks with *, self:: and static:: in… | +0.0 % | +0.8 % | php-parser +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46213814152) |
| [#13191](https://github.com/vimeo/psalm/pull/13191) | 2026-11-14 | fix(call): do not crash on a method call on a variable typed with an … | +0.0 % | +0.7 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46282050227) |
| [#13703](https://github.com/vimeo/psalm/pull/13703) | 2026-11-14 | fix(properties): a class extending a universal object crate keeps the… | +0.0 % | +0.6 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46353463682) |
| [#14307](https://github.com/vimeo/psalm/pull/14307) | 2026-11-20 | Share the integer comparison narrowing of the two simple reconcilers | -0.0 % | +0.5 % | psl +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46234896830) |
| [#13665](https://github.com/vimeo/psalm/pull/13665) | 2026-11-13 | Honour FORCE_COLOR and share color detection across CLIs | +0.0 % | +0.5 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46275934768) |
| [#14824](https://github.com/vimeo/psalm/pull/14824) | 2026-11-24 | Report MixedArrayAccess when a non-empty offset check is stored in a … | +0.0 % | +0.5 % | phpunit +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46222439503) |
| [#13180](https://github.com/vimeo/psalm/pull/13180) | 2026-11-15 | fix(arrays): report an offset that can't be an array key when assigni… | +0.0 % | +0.5 % | wordpress +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46259791211) |
| [#15184](https://github.com/vimeo/psalm/pull/15184) | 2026-11-27 | fix(array): an offset write keeps the values of the other keys possib… | +0.0 % | +0.5 % | symfony +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46279427027) |
| [#14321](https://github.com/vimeo/psalm/pull/14321) | 2026-11-22 | fix(stubs): strtolower and mb_strtolower of string literals are the l… | +0.0 % | +0.5 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46228121305) |

## Dernières mesures

| Date (UTC) | Type | Base → head | Mémoire | Temps | Verdict | Run |
|---|---|---|---|---|---|---|
| 2026-11-30 05:44:21 | step (random unmeasured step) | [`d37a7b8cba`](https://github.com/vimeo/psalm/commit/d37a7b8cba7fa100c21711e2a34b523b1618f2f8) → [`ff44ffd241`](https://github.com/vimeo/psalm/commit/ff44ffd241bccef67cb808e8f8de9f1b7df4e0c6) | +0.0 % | -0.1 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46361070413) |
| 2026-11-30 05:39:37 | step (inside an unexplained span) | [`950f674bec`](https://github.com/vimeo/psalm/commit/950f674becb4d3e8d6165bd01a6c066d597b4747) → [`ec9113316e`](https://github.com/vimeo/psalm/commit/ec9113316eb8bd4607b62c628e7b27afdc74badc) | -0.0 % | +0.1 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46360422478) |
| 2026-11-30 05:33:44 | step (random unmeasured step) | [`f849074942`](https://github.com/vimeo/psalm/commit/f849074942b07c7dba7295750482503cba303668) → [`517e4a5932`](https://github.com/vimeo/psalm/commit/517e4a5932cc6ad2db1d9057eec6ad4537955a79) | -0.0 % | -0.6 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46359852209) |
| 2026-11-30 05:28:46 | step (inside an unexplained span) | [`976000e35b`](https://github.com/vimeo/psalm/commit/976000e35b19485bbb9ca55e5dd74e27ea1ad688) → [`d0af7acaf8`](https://github.com/vimeo/psalm/commit/d0af7acaf827a4ad41744be15c149d0ef6de4d64) | +0.0 % | -0.5 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46359283821) |
| 2026-11-30 05:23:37 | step (random unmeasured step) | [`3171b09f23`](https://github.com/vimeo/psalm/commit/3171b09f237ff5b5f55b4d1ba25f75901d52907d) → [`976e9d10ec`](https://github.com/vimeo/psalm/commit/976e9d10ec4a1e5de5270fb9c0c8e97a50ab7aeb) | -0.0 % | -0.1 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46358714773) |
| 2026-11-30 05:18:31 | step (inside an unexplained span) | [`02ba97ce4d`](https://github.com/vimeo/psalm/commit/02ba97ce4d43a15cbdf79054ad7aa70b9ce1bce3) → [`0d1eecb1f9`](https://github.com/vimeo/psalm/commit/0d1eecb1f9d938f2d2f4fdb74f5ab8e6286bb35c) | +0.0 % | +0.1 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46358055283) |
| 2026-11-30 05:12:41 | span (8 steps) | [`dd5ef7f5bb`](https://github.com/vimeo/psalm/commit/dd5ef7f5bb2ddabbebf7a7e2a5c506c08c5f4325) → [`d20aa0f408`](https://github.com/vimeo/psalm/commit/d20aa0f40831f0d470a10205d83c409d9e5bbe5b) | +0.1 % | -0.0 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46357402597) |
| 2026-11-30 05:06:31 | step (inside an unexplained span) | [`1bb13123a7`](https://github.com/vimeo/psalm/commit/1bb13123a761becb007413566ebb780df65f9a17) → [`1552477079`](https://github.com/vimeo/psalm/commit/1552477079626714b2b4bde810c38f2112991c89) | +0.0 % | +0.1 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46356668779) |
| 2026-11-30 04:59:37 | step (inside an unexplained span) | [`3a143555e5`](https://github.com/vimeo/psalm/commit/3a143555e5623e5b109da423f5b4191f37eafbed) → [`75bed5ca44`](https://github.com/vimeo/psalm/commit/75bed5ca44f98991690651a634c783d63491b415) | +0.0 % | +0.0 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46356146308) |
| 2026-11-30 04:54:13 | step (inside an unexplained span) | [`f7bfd8c032`](https://github.com/vimeo/psalm/commit/f7bfd8c032075b8934de297d527b671e9a455944) → [`0f412b3bb6`](https://github.com/vimeo/psalm/commit/0f412b3bb6f8c05b70d030acbd244b16ee295d95) | +0.0 % | -0.2 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46355748427) |
| 2026-11-30 04:50:12 | step (random unmeasured step) | [`f7954a449b`](https://github.com/vimeo/psalm/commit/f7954a449b4648a071d5e2ef2f77d476e4b7e422) → [`e91e0f8269`](https://github.com/vimeo/psalm/commit/e91e0f82695c29c79f2a20641cef318c1cf205bf) | -0.0 % | -0.8 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46355240269) |
| 2026-11-30 04:45:14 | control (repeat a measured step) | [`fdaf68d911`](https://github.com/vimeo/psalm/commit/fdaf68d91103c5e1c9203c36bd6536bac6acdce7) → [`0dafce7783`](https://github.com/vimeo/psalm/commit/0dafce7783c0caf49da9f6ebe3ba7d52b12110f1) | +0.0 % | -0.2 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46354783597) |
| 2026-11-30 04:40:47 | span (32 steps) | [`177a64989e`](https://github.com/vimeo/psalm/commit/177a64989e46de4434da1eb6492178d75e70fa83) → [`f1521c1712`](https://github.com/vimeo/psalm/commit/f1521c1712fe068239c2159202df66d3c8e0d628) | +0.8 % | +1.1 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46354070787) |
| 2026-11-30 04:33:59 | step (random unmeasured step) | [`c73985308e`](https://github.com/vimeo/psalm/commit/c73985308eaa5e9431ccc4e168e160c0d70b210c) → [`159b03e45f`](https://github.com/vimeo/psalm/commit/159b03e45f882168130f94eb0fb266dbfd6c8e56) | +0.0 % | +0.6 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46353463682) |
| 2026-11-30 04:28:17 | step (inside an unexplained span) | [`fc94bfabfa`](https://github.com/vimeo/psalm/commit/fc94bfabfa82dff6e0e4c29e0389a9e4c0af9c32) → [`8e26c17ea5`](https://github.com/vimeo/psalm/commit/8e26c17ea5365f3d1dacfc985d3119b574403ed7) | +0.0 % | -0.5 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46353027381) |
| 2026-11-30 04:24:06 | step (inside an unexplained span) | [`640ad49820`](https://github.com/vimeo/psalm/commit/640ad4982060b3afba1af1829eca6d6e7b390136) → [`2ffd0cae19`](https://github.com/vimeo/psalm/commit/2ffd0cae190068430f015500b4f458df1c0fe902) | -0.0 % | -0.4 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46352492368) |
| 2026-11-30 04:19:09 | step (random unmeasured step) | [`6a3ca1e0c8`](https://github.com/vimeo/psalm/commit/6a3ca1e0c879e8fc09091787bc086ac5fcfec977) → [`b836b7423c`](https://github.com/vimeo/psalm/commit/b836b7423c4d89c7324ca05e4552e98ee423c8ee) | +0.0 % | -0.1 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46351927996) |
| 2026-11-30 04:13:55 | step (inside an unexplained span) | [`8243909baa`](https://github.com/vimeo/psalm/commit/8243909baa04e9a3fd641bdb8f26295bf4c71871) → [`6f56332ec9`](https://github.com/vimeo/psalm/commit/6f56332ec9761080b9c17aee40badde56e4d5727) | -0.0 % | -1.3 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46351347267) |
| 2026-11-30 04:08:30 | step (inside an unexplained span) | [`b065d0e7be`](https://github.com/vimeo/psalm/commit/b065d0e7be9b2eddfcca3ec89cdee46b27e25ea8) → [`a5fafb9462`](https://github.com/vimeo/psalm/commit/a5fafb9462df926ce7b89f84ab23d865d9bbc94b) | -0.0 % | +0.2 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46350752061) |
| 2026-11-30 04:02:45 | step (inside an unexplained span) | [`552ec0d66a`](https://github.com/vimeo/psalm/commit/552ec0d66a2bf3083e93f1b14ce243ec47cd0a35) → [`556c56d2c0`](https://github.com/vimeo/psalm/commit/556c56d2c0ff55c8a1d876b7cff28dc5df5d117e) | -0.0 % | +0.2 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46350199192) |

<!-- generated:end -->
