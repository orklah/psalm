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

_Mis à jour le 2026-11-30 10:56 UTC — 371 mesures, 264/1396 étapes pertinentes mesurées (1458 étapes depuis `7.0.0`, jusqu’à [`57b980e3d9`](https://github.com/vimeo/psalm/commit/57b980e3d9fa2266bc0848db1c6543a13a1c8b0c))._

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
    line [0, 0.01, 0.01, 0.02, 0.05, 0.05, 0.11, 0.11, 0.11, 0.12, 0.12, -4.05, -3.97, -3.95, -3.89, -3.89, -3.75, -3.57, -3.43, -3.43, -3.43, -2.96, -2.93, -2.43, -2.4, -2.38, -2.38, -2.38, -2.4]
```

```mermaid
xychart-beta
    title "Temps cumulé depuis 7.0.0 (%)"
    x-axis ["11-02", "11-03", "11-04", "11-05", "11-06", "11-07", "11-08", "11-09", "11-10", "11-11", "11-12", "11-13", "11-14", "11-15", "11-16", "11-17", "11-18", "11-19", "11-20", "11-21", "11-22", "11-23", "11-24", "11-25", "11-26", "11-27", "11-28", "11-29", "11-30"]
    y-axis "%"
    line [-0.32, -0.27, -0.27, -0.08, -0.82, -0.85, -3.18, -4.23, -4.24, -6.38, -6.38, -1.7, -2.62, -3.06, -4.98, -4.95, -6.55, -4.76, -1.44, -0.53, -2.07, -2.46, -0.89, 0.08, -2.84, -2.69, -3.59, -4.43, -6.16]
```

| Projet | Ref | Mémoire cumulée | Temps cumulé | Étapes |
|---|---|---|---|---|
| amphp-amp | `73c38b323f` | +2.9 % | -22.4 % | 264 |
| doctrine-orm | `4487f85040` | -6.3 % | -22.2 % | 264 |
| drupal | `2d587c5351` | -3.5 % | -14.5 % | 262 |
| guzzle-promises | `094d0ec418` | +1.6 % | -15.2 % | 264 |
| laravel | `1449bf2410` | -1.5 % | -20.0 % | 262 |
| monolog | `d7059e4c69` | -3.3 % | -6.3 % | 264 |
| php-parser | `9e33da9553` | -2.0 % | +7.7 % | 262 |
| phpunit | `4821376960` | -3.4 % | +18.2 % | 264 |
| psl | `f537759b58` | -1.8 % | +4.6 % | 262 |
| symfony | `bf87b9fa8f` | -7.6 % | -10.0 % | 255 |
| tempest | `8fe1705c91` | +0.2 % | +5.4 % | 262 |
| webmozarts-assert | `8a163706bb` | +4.5 % | -30.1 % | 264 |
| wordpress | `97382397b2` | -10.4 % | +40.5 % | 262 |

## Spans

Mesure directe d’un intervalle, comparée à la somme des étapes mesurées dedans. Un écart au-delà de 1 % (mémoire) ou 5 % (temps) fait mesurer en priorité ses étapes non mesurées.

| Base → head | Étapes | Mémoire (span / étapes) | Temps (span / étapes) | Non mesurées | Run |
|---|---|---|---|---|---|
| [`e3250d13ba`](https://github.com/vimeo/psalm/commit/e3250d13bab421024b36c842676a8cf2f2ab2dde) → [`6ac6a2ac55`](https://github.com/vimeo/psalm/commit/6ac6a2ac55703efe180026d470a942a4d422caf9) | 8 | +0.0 % / +0.0 % | +0.2 % / -0.1 % | 7 | [run](https://github.com/orklah/psalm/actions/runs/46399889582) |
| [`201dea0fc5`](https://github.com/vimeo/psalm/commit/201dea0fc5863859871c0d46f86e0e9e167974d8) → [`c55cedc048`](https://github.com/vimeo/psalm/commit/c55cedc048aa9f2e8add0a6e4fd2754265f2837c) | 149 | +0.8 % / +0.5 % | +5.9 % / +1.1 % | 122 | [run](https://github.com/orklah/psalm/actions/runs/46378484078) |
| [`201dea0fc5`](https://github.com/vimeo/psalm/commit/201dea0fc5863859871c0d46f86e0e9e167974d8) → [`c55cedc048`](https://github.com/vimeo/psalm/commit/c55cedc048aa9f2e8add0a6e4fd2754265f2837c) | 149 | -0.1 % / +0.5 % | +4.8 % / +1.1 % | 122 | [run](https://github.com/orklah/psalm/actions/runs/46377730867) |
| [`11ded6cb8d`](https://github.com/vimeo/psalm/commit/11ded6cb8dae91ced2889895a9ae4231ec178cc2) → [`9028ade768`](https://github.com/vimeo/psalm/commit/9028ade7688169cce5acae0489a9caa3fbe1c45c) | 2 | +0.1 % / +0.0 % | +0.0 % / +0.0 % | 2 | [run](https://github.com/orklah/psalm/actions/runs/46376931009) |
| [`11ded6cb8d`](https://github.com/vimeo/psalm/commit/11ded6cb8dae91ced2889895a9ae4231ec178cc2) → [`9028ade768`](https://github.com/vimeo/psalm/commit/9028ade7688169cce5acae0489a9caa3fbe1c45c) | 2 | +0.1 % / +0.0 % | +0.5 % / +0.0 % | 2 | [run](https://github.com/orklah/psalm/actions/runs/46376157873) |
| [`950f674bec`](https://github.com/vimeo/psalm/commit/950f674becb4d3e8d6165bd01a6c066d597b4747) → [`11ded6cb8d`](https://github.com/vimeo/psalm/commit/11ded6cb8dae91ced2889895a9ae4231ec178cc2) | 68 | -6.9 % / +0.0 % | -9.1 % / +1.1 % | 51 | [run](https://github.com/orklah/psalm/actions/runs/46375412015) |
| [`950f674bec`](https://github.com/vimeo/psalm/commit/950f674becb4d3e8d6165bd01a6c066d597b4747) → [`11ded6cb8d`](https://github.com/vimeo/psalm/commit/11ded6cb8dae91ced2889895a9ae4231ec178cc2) | 68 | -6.9 % / +0.0 % | -8.6 % / +1.1 % | 51 | [run](https://github.com/orklah/psalm/actions/runs/46374638111) |
| [`9e0d0f88bc`](https://github.com/vimeo/psalm/commit/9e0d0f88bc0a4233357a9aeb4b32da060644e196) → [`854cda3591`](https://github.com/vimeo/psalm/commit/854cda359122cfbbb2851e1151595d3bf8706ab1) | 86 | +0.6 % / +0.2 % | +2.6 % / +2.0 % | 65 | [run](https://github.com/orklah/psalm/actions/runs/46373984905) |
| [`9e0d0f88bc`](https://github.com/vimeo/psalm/commit/9e0d0f88bc0a4233357a9aeb4b32da060644e196) → [`854cda3591`](https://github.com/vimeo/psalm/commit/854cda359122cfbbb2851e1151595d3bf8706ab1) | 86 | +0.6 % / +0.2 % | +3.3 % / +2.0 % | 65 | [run](https://github.com/orklah/psalm/actions/runs/46373201847) |
| [`42482e049d`](https://github.com/vimeo/psalm/commit/42482e049dd4d18476529bc0333528fd970c98bc) → [`4b13e50d24`](https://github.com/vimeo/psalm/commit/4b13e50d247647ce1fb4db6da00965636f7e0dec) | 8 | +0.5 % / +0.0 % | +1.7 % / +0.0 % | 7 | [run](https://github.com/orklah/psalm/actions/runs/46366676959) |
| [`4469b8569d`](https://github.com/vimeo/psalm/commit/4469b8569d7ecf713b034da6bc71583e7781fa6e) → [`19e31003a1`](https://github.com/vimeo/psalm/commit/19e31003a14ba1c117286e522f1fc095750b88e6) | 64 | +0.1 % / +0.0 % | +0.7 % / -1.5 % | 49 | [run](https://github.com/orklah/psalm/actions/runs/46364795564) |
| [`d5a5596080`](https://github.com/vimeo/psalm/commit/d5a5596080751f0d94e748491362879e23056a7e) → [`b36a22dc3d`](https://github.com/vimeo/psalm/commit/b36a22dc3dcae086078a0e53d4fd237f9aeaf52a) | 64 | +0.2 % / +0.0 % | +1.3 % / -0.8 % | 49 | [run](https://github.com/orklah/psalm/actions/runs/46362736850) |
| [`dd5ef7f5bb`](https://github.com/vimeo/psalm/commit/dd5ef7f5bb2ddabbebf7a7e2a5c506c08c5f4325) → [`d20aa0f408`](https://github.com/vimeo/psalm/commit/d20aa0f40831f0d470a10205d83c409d9e5bbe5b) | 8 | +0.1 % / +0.0 % | -0.0 % / +0.0 % | 8 | [run](https://github.com/orklah/psalm/actions/runs/46357402597) |
| [`177a64989e`](https://github.com/vimeo/psalm/commit/177a64989e46de4434da1eb6492178d75e70fa83) → [`f1521c1712`](https://github.com/vimeo/psalm/commit/f1521c1712fe068239c2159202df66d3c8e0d628) | 32 | +0.8 % / +0.5 % | +1.1 % / +0.5 % | 25 | [run](https://github.com/orklah/psalm/actions/runs/46354070787) |
| [`c2994e8cb1`](https://github.com/vimeo/psalm/commit/c2994e8cb18ad2ed532d72e4b95eb969639d5af3) → [`b72246d45c`](https://github.com/vimeo/psalm/commit/b72246d45c0cd26746728f4dfe8737650f10177a) | 32 | +0.1 % / +0.0 % | +0.9 % / -0.4 % | 24 | [run](https://github.com/orklah/psalm/actions/runs/46347951995) |
| [`c216732b91`](https://github.com/vimeo/psalm/commit/c216732b918c01d278ddd7102aba8ead89fcf73e) → [`0f412b3bb6`](https://github.com/vimeo/psalm/commit/0f412b3bb6f8c05b70d030acbd244b16ee295d95) | 8 | +0.0 % / +0.0 % | -0.2 % / -0.1 % | 6 | [run](https://github.com/orklah/psalm/actions/runs/46346347070) |
| [`e168f45c70`](https://github.com/vimeo/psalm/commit/e168f45c7009328add6823f3909019ffb2346a5e) → [`60790a1e2f`](https://github.com/vimeo/psalm/commit/60790a1e2fbceed13d75fb1035713493d4c235f1) | 32 | +0.1 % / +0.0 % | -0.7 % / -1.6 % | 23 | [run](https://github.com/orklah/psalm/actions/runs/46337758584) |
| [`ca4690d7b1`](https://github.com/vimeo/psalm/commit/ca4690d7b17c1c0615128076a03c720db3900cc9) → [`ee00cd0dbf`](https://github.com/vimeo/psalm/commit/ee00cd0dbf8a6a8c3efe255905dedea41c692822) | 8 | +0.0 % / +0.0 % | -0.6 % / -0.1 % | 4 | [run](https://github.com/orklah/psalm/actions/runs/46334306976) |
| [`2cdbeb0d89`](https://github.com/vimeo/psalm/commit/2cdbeb0d89db0620230647ac572843e8872f3376) → [`9d51050938`](https://github.com/vimeo/psalm/commit/9d51050938c73b2b85c423c733f8f7b195dd3619) | 64 | -3.7 % / +0.1 % | -3.7 % / +3.9 % | 43 | [run](https://github.com/orklah/psalm/actions/runs/46333236104) |
| [`618ca49c75`](https://github.com/vimeo/psalm/commit/618ca49c75d3fd828e58ee76f166329bb56794e7) → [`8759576d30`](https://github.com/vimeo/psalm/commit/8759576d3068902973351d3c42b6790f54bdacc5) | 1445 | -12.0 % / -2.4 % | +14.0 % / -3.3 % | 1130 | [run](https://github.com/orklah/psalm/actions/runs/46321146118) |

## Plus fortes hausses de mémoire

| Étape | Date | Sujet | Mémoire | Temps | Pire projet (mémoire) | Mesures |
|---|---|---|---|---|---|---|
| [#13539](https://github.com/vimeo/psalm/pull/13539) | 2026-11-25 | [7.x] Report taint flows after the resolution's fixed point: resoluti… | +0.5 % | -0.1 % | drupal +2.9 % | [1](https://github.com/orklah/psalm/actions/runs/46203573357) [2](https://github.com/orklah/psalm/actions/runs/46203973505) |
| [#14683](https://github.com/vimeo/psalm/pull/14683) | 2026-11-23 | Report the extensions the PHP 8.6 stub image doesn't build yet | +0.4 % | +1.0 % | amphp-amp +1.8 % | [1](https://github.com/orklah/psalm/actions/runs/46394869801) |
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

## Plus fortes baisses de mémoire

| Étape | Date | Sujet | Mémoire | Temps | Pire projet (mémoire) | Mesures |
|---|---|---|---|---|---|---|
| [#13536](https://github.com/vimeo/psalm/pull/13536) | 2026-11-13 | [7.x] Keep taint graph nodes as compact rows: worker results ~600 MB … | -4.2 % | +4.2 % | webmozarts-assert +1.2 % | [1](https://github.com/orklah/psalm/actions/runs/46199173542) [2](https://github.com/orklah/psalm/actions/runs/46199587894) [3](https://github.com/orklah/psalm/actions/runs/46217627295) |
| [#14979](https://github.com/vimeo/psalm/pull/14979) | 2026-11-25 | fix(taint): an unpacked element no longer taints the parameter of ano… | -0.1 % | +0.2 % | psl +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46279923400) |
| [#13651](https://github.com/vimeo/psalm/pull/13651) | 2026-11-19 | Report a sink of a variadic parameter once for an argument after its … | -0.1 % | -0.0 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46329465177) |
| [#15119](https://github.com/vimeo/psalm/pull/15119) | 2026-11-26 | Locate docblock issues on the tag's line when the node has no doc com… | -0.0 % | -0.4 % | amphp-amp -0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46400748563) |
| [`fa80ab542b`](https://github.com/vimeo/psalm/commit/fa80ab542b28cb269a9bda6b3f48f1af4e8f49d5) | 2026-11-25 | Update the files composer build generates | -0.0 % | +0.3 % | doctrine-orm +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46231574514) |
| [`6f56332ec9`](https://github.com/vimeo/psalm/commit/6f56332ec9761080b9c17aee40badde56e4d5727) | 2026-11-26 | Skip the narrowed-variable check for variables that don't mention it … | -0.0 % | -1.3 % | guzzle-promises +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46351347267) |
| [#12547](https://github.com/vimeo/psalm/pull/12547) | 2026-11-13 | Fix: method with an unknown parameter class is analysed when its file… | -0.0 % | +0.5 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46216517854) |
| [#14039](https://github.com/vimeo/psalm/pull/14039) | 2026-11-17 | Keep a mixed variable mixed after an if that only wrote its offsets | -0.0 % | +0.3 % | drupal +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46394065899) |
| [`e11ccdbe3e`](https://github.com/vimeo/psalm/commit/e11ccdbe3edab93053e15688f8220af91d15853d) | 2026-11-30 | Avoid copying unchanged tokens during type qualification (#15472) | -0.0 % | +0.2 % | doctrine-orm +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46402802835) |
| [#15215](https://github.com/vimeo/psalm/pull/15215) | 2026-11-27 | Keep static intersections bound to their receiver | -0.0 % | -1.4 % | phpunit +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46296378681) |
| [`cd2b9e31a7`](https://github.com/vimeo/psalm/commit/cd2b9e31a709d493cd7545c91eacdb5c9eddb1ea) | 2026-11-30 | perf(type-parser): remove the parse tree destructor #0 (#15471) | -0.0 % | -0.9 % | doctrine-orm +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46401818308) |
| [#15424](https://github.com/vimeo/psalm/pull/15424) | 2026-11-29 | fix(reconciler): an optional object shape property may stay unset aft… | -0.0 % | -0.4 % | php-parser +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46324404102) |
| [#14593](https://github.com/vimeo/psalm/pull/14593) | 2026-11-24 | fix(constants): a class constant fetched on a variable of several cla… | -0.0 % | -0.5 % | tempest +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46255370560) |
| [#13435](https://github.com/vimeo/psalm/pull/13435) | 2026-11-20 | fix(call): the out type of a by-ref param reads the templates bound b… | -0.0 % | -0.1 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46325466865) |
| [`57b980e3d9`](https://github.com/vimeo/psalm/commit/57b980e3d9fa2266bc0848db1c6543a13a1c8b0c) | 2026-11-30 | fix(type-parser): free the parse tree after a parse error #0 (#15476) | -0.0 % | -0.7 % | monolog +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46403745328) |

## Plus fortes hausses de temps

| Étape | Date | Sujet | Mémoire | Temps | Pire projet (mémoire) | Mesures |
|---|---|---|---|---|---|---|
| [#13536](https://github.com/vimeo/psalm/pull/13536) | 2026-11-13 | [7.x] Keep taint graph nodes as compact rows: worker results ~600 MB … | -4.2 % | +4.2 % | webmozarts-assert +1.2 % | [1](https://github.com/orklah/psalm/actions/runs/46199173542) [2](https://github.com/orklah/psalm/actions/runs/46199587894) [3](https://github.com/orklah/psalm/actions/runs/46217627295) |
| [#14400](https://github.com/vimeo/psalm/pull/14400) | 2026-11-20 | Report escaped values placed where their escaping doesn't protect them | +0.1 % | +3.2 % | webmozarts-assert +0.4 % | [1](https://github.com/orklah/psalm/actions/runs/46338717844) [2](https://github.com/orklah/psalm/actions/runs/46369189075) [3](https://github.com/orklah/psalm/actions/runs/46370038690) |
| [#14994](https://github.com/vimeo/psalm/pull/14994) | 2026-11-25 | Fix the template a class-string<T>\|T parameter binds from a class str… | +0.0 % | +1.5 % | doctrine-orm +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46280881331) |
| [#14167](https://github.com/vimeo/psalm/pull/14167) | 2026-11-19 | Forget the memoized results of the methods of an object when one of i… | +0.0 % | +1.2 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46315125456) |
| [#14683](https://github.com/vimeo/psalm/pull/14683) | 2026-11-23 | Report the extensions the PHP 8.6 stub image doesn't build yet | +0.4 % | +1.0 % | amphp-amp +1.8 % | [1](https://github.com/orklah/psalm/actions/runs/46394869801) |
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

## Dernières mesures

| Date (UTC) | Type | Base → head | Mémoire | Temps | Verdict | Run |
|---|---|---|---|---|---|---|
| 2026-11-30 10:56:13 | step (new merge) | [`11ca3e0fd9`](https://github.com/vimeo/psalm/commit/11ca3e0fd91d05772251ace708af5a4dcb10a546) → [`57b980e3d9`](https://github.com/vimeo/psalm/commit/57b980e3d9fa2266bc0848db1c6543a13a1c8b0c) | -0.0 % | -0.7 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46403745328) |
| 2026-11-30 10:50:31 | step (new merge) | [`cd2b9e31a7`](https://github.com/vimeo/psalm/commit/cd2b9e31a709d493cd7545c91eacdb5c9eddb1ea) → [`e11ccdbe3e`](https://github.com/vimeo/psalm/commit/e11ccdbe3edab93053e15688f8220af91d15853d) | -0.0 % | +0.2 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46402802835) |
| 2026-11-30 10:44:23 | step (new merge) | [`3d252c8d94`](https://github.com/vimeo/psalm/commit/3d252c8d94f53192c00fbdb17a409e779f13c6e5) → [`cd2b9e31a7`](https://github.com/vimeo/psalm/commit/cd2b9e31a709d493cd7545c91eacdb5c9eddb1ea) | -0.0 % | -0.9 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46401818308) |
| 2026-11-30 10:37:48 | step (inside an unexplained span) | [`6f56332ec9`](https://github.com/vimeo/psalm/commit/6f56332ec9761080b9c17aee40badde56e4d5727) → [`0b46ce69a5`](https://github.com/vimeo/psalm/commit/0b46ce69a55effa97368026c425a4d1eff26ae4f) | -0.0 % | -0.4 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46400748563) |
| 2026-11-30 10:31:03 | span (8 steps) | [`e3250d13ba`](https://github.com/vimeo/psalm/commit/e3250d13bab421024b36c842676a8cf2f2ab2dde) → [`6ac6a2ac55`](https://github.com/vimeo/psalm/commit/6ac6a2ac55703efe180026d470a942a4d422caf9) | +0.0 % | +0.2 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46399889582) |
| 2026-11-30 10:25:38 | step (random unmeasured step) | [`8d714399b1`](https://github.com/vimeo/psalm/commit/8d714399b14cfc7fbf6ca3aa2af99fe62bbd6810) → [`6e66b1fc50`](https://github.com/vimeo/psalm/commit/6e66b1fc507664536b4832498876a9a97e070787) | +0.0 % | +0.5 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46399072193) |
| 2026-11-30 10:20:25 | step (random unmeasured step) | [`1e7fc22882`](https://github.com/vimeo/psalm/commit/1e7fc2288283f55db884ea81479a5e09119068f2) → [`a7ff8cae27`](https://github.com/vimeo/psalm/commit/a7ff8cae27040b341477aa4cb55ffa538d864ead) | +0.0 % | -0.1 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46398208366) |
| 2026-11-30 10:14:56 | step (inside an unexplained span) | [`3167277081`](https://github.com/vimeo/psalm/commit/31672770818a9904f4e9a57bb5ec4442893cfed4) → [`3ac6818a85`](https://github.com/vimeo/psalm/commit/3ac6818a850bc22efed6a2c4015b455f799d9029) | +0.0 % | -0.4 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46397377462) |
| 2026-11-30 10:09:42 | step (random unmeasured step) | [`b391970b4c`](https://github.com/vimeo/psalm/commit/b391970b4c9d7564a4903ccfbeb7648920f5a76d) → [`c348163cf0`](https://github.com/vimeo/psalm/commit/c348163cf0805a4059aada068c8406a932f87bd9) | -0.0 % | -0.7 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46396570075) |
| 2026-11-30 10:04:46 | step (random unmeasured step) | [`3db188752a`](https://github.com/vimeo/psalm/commit/3db188752aba5d29fb70b83aef7ce11c1ea14c1a) → [`c1d0d363bb`](https://github.com/vimeo/psalm/commit/c1d0d363bbf4ac8b0c0826968911c28b0f9f0b5c) | +0.0 % | -0.1 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46395663967) |
| 2026-11-30 09:59:00 | step (inside an unexplained span) | [`81915eedc9`](https://github.com/vimeo/psalm/commit/81915eedc9ad8084fa0e0424dd7610fc94c2f5bd) → [`698bae17c9`](https://github.com/vimeo/psalm/commit/698bae17c9c16b7be282bc6f42aa53e1e381e4f4) | +0.4 % | +1.0 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46394869801) |
| 2026-11-30 09:53:52 | step (inside an unexplained span) | [`2caf523383`](https://github.com/vimeo/psalm/commit/2caf523383e6994293172c101c17b405638c5e7f) → [`49a8baef0a`](https://github.com/vimeo/psalm/commit/49a8baef0a907bfaeb399a19e2dfa7341d2aaae8) | -0.0 % | +0.3 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46394065899) |
| 2026-11-30 09:48:42 | step (random unmeasured step) | [`c2f6a7f6b8`](https://github.com/vimeo/psalm/commit/c2f6a7f6b821f9d1549b159afc434c9ac85e6b67) → [`3c3f52d4cc`](https://github.com/vimeo/psalm/commit/3c3f52d4cca9541b159b587310ce3c7cb05d0d1d) | -0.0 % | -0.3 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46393079298) |
| 2026-11-30 09:42:24 | step (random unmeasured step) | [`c7f207dca4`](https://github.com/vimeo/psalm/commit/c7f207dca4a75a4b072fa3ee8f90c80d931bbbe1) → [`78f8a907b8`](https://github.com/vimeo/psalm/commit/78f8a907b805e08c74b4ae33a1799fa8c7b395af) | +0.0 % | -0.4 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46392133813) |
| 2026-11-30 09:36:24 | step (new merge) | [`153f4dbf4c`](https://github.com/vimeo/psalm/commit/153f4dbf4caa16a5e6e53a9275645d87268a2bae) → [`3d252c8d94`](https://github.com/vimeo/psalm/commit/3d252c8d94f53192c00fbdb17a409e779f13c6e5) | -0.0 % | -0.1 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46390880410) |
| 2026-11-30 09:28:38 | step (inside an unexplained span) | [`214799d3bf`](https://github.com/vimeo/psalm/commit/214799d3bf9e44e99648302e9d7578f4109c44f4) → [`8386149e4d`](https://github.com/vimeo/psalm/commit/8386149e4d9177655fe71f6f206ede5a6bf2eb54) | +0.0 % | -0.6 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46390182572) |
| 2026-11-30 09:24:13 | step (inside an unexplained span) | [`5c8258d8c6`](https://github.com/vimeo/psalm/commit/5c8258d8c66d30bfc04c6b0754ce7c15ab406fe9) → [`03caf34211`](https://github.com/vimeo/psalm/commit/03caf34211af5c2c9ca1fb000260e8cb11045860) | +0.0 % | +0.1 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46389267418) |
| 2026-11-30 09:18:23 | step (random unmeasured step) | [`419de43eb4`](https://github.com/vimeo/psalm/commit/419de43eb4e55d3afe31d78aa5ade65bc39308d7) → [`cd987ac72c`](https://github.com/vimeo/psalm/commit/cd987ac72c0f787a17e7fdd96c734b2e3aab84fe) | +0.0 % | +0.0 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46388423418) |
| 2026-11-30 09:12:52 | step (new merge) | [`1a5cfe993f`](https://github.com/vimeo/psalm/commit/1a5cfe993f8cb566807633682812463c4c73ac50) → [`153f4dbf4c`](https://github.com/vimeo/psalm/commit/153f4dbf4caa16a5e6e53a9275645d87268a2bae) | -0.0 % | -0.1 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46387617298) |
| 2026-11-30 09:07:31 | step (random unmeasured step) | [`1f30173dd2`](https://github.com/vimeo/psalm/commit/1f30173dd281366e59240f9103f95283f656f00e) → [`3b8e82edbc`](https://github.com/vimeo/psalm/commit/3b8e82edbceb4317136f086f083b4dc9a11ca5a5) | +0.0 % | +0.2 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46386706214) |

<!-- generated:end -->
