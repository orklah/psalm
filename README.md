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

_Mis à jour le 2026-11-30 13:17 UTC — 396 mesures, 283/1396 étapes pertinentes mesurées (1458 étapes depuis `7.0.0`, jusqu’à [`57b980e3d9`](https://github.com/vimeo/psalm/commit/57b980e3d9fa2266bc0848db1c6543a13a1c8b0c))._

Bruit mesuré (A/A, 7 mesures) : écart-type 0.00 % en mémoire, 0.40 % en temps.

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
    line [0, 0.01, 0.01, 0.02, 0.05, 0.05, 0.11, 0.11, 0.11, 0.12, 0.12, -4.05, -3.97, -3.97, -3.91, -3.91, -3.77, -3.6, -3.46, -3.45, -3.45, -2.99, -2.95, -2.45, -2.43, -2.39, -2.39, -2.4, -2.42]
```

```mermaid
xychart-beta
    title "Temps cumulé depuis 7.0.0 (%)"
    x-axis ["11-02", "11-03", "11-04", "11-05", "11-06", "11-07", "11-08", "11-09", "11-10", "11-11", "11-12", "11-13", "11-14", "11-15", "11-16", "11-17", "11-18", "11-19", "11-20", "11-21", "11-22", "11-23", "11-24", "11-25", "11-26", "11-27", "11-28", "11-29", "11-30"]
    y-axis "%"
    line [-0.32, -0.27, -0.27, -0.08, -0.82, -0.85, -4.59, -5.53, -5.48, -7.59, -7.84, -3.47, -4.28, -4.73, -6.54, -6.52, -8.09, -6.31, -3.05, -2.15, -3.66, -4.01, -2.47, -1.51, -4.46, -3.42, -4.31, -5.15, -7.25]
```

| Projet | Ref | Mémoire cumulée | Temps cumulé | Étapes |
|---|---|---|---|---|
| amphp-amp | `73c38b323f` | +2.8 % | -26.1 % | 283 |
| doctrine-orm | `4487f85040` | -6.3 % | -7.3 % | 283 |
| drupal | `2d587c5351` | -3.5 % | -12.2 % | 281 |
| guzzle-promises | `094d0ec418` | +1.6 % | -19.1 % | 283 |
| laravel | `1449bf2410` | -1.5 % | -26.3 % | 281 |
| monolog | `d7059e4c69` | -3.3 % | -9.0 % | 283 |
| php-parser | `9e33da9553` | -2.0 % | +4.6 % | 281 |
| phpunit | `4821376960` | -3.4 % | +27.8 % | 283 |
| psl | `f537759b58` | -1.8 % | +13.7 % | 281 |
| symfony | `bf87b9fa8f` | -8.0 % | -10.1 % | 274 |
| tempest | `8fe1705c91` | +0.2 % | +0.1 % | 281 |
| webmozarts-assert | `8a163706bb` | +4.5 % | -43.6 % | 283 |
| wordpress | `97382397b2` | -10.4 % | +38.9 % | 281 |

## Spans

Mesure directe d’un intervalle, comparée à la somme des étapes mesurées dedans. Un écart au-delà de 1 % (mémoire) ou 5 % (temps) fait mesurer en priorité ses étapes non mesurées.

| Base → head | Étapes | Mémoire (span / étapes) | Temps (span / étapes) | Non mesurées | Run |
|---|---|---|---|---|---|
| [`552ec0d66a`](https://github.com/vimeo/psalm/commit/552ec0d66a2bf3083e93f1b14ce243ec47cd0a35) → [`c2ce1af8db`](https://github.com/vimeo/psalm/commit/c2ce1af8db6d73cf8b11bc2d05ec0d85b9e5de2a) | 8 | +0.0 % / -0.0 % | -0.1 % / +0.1 % | 6 | [run](https://github.com/orklah/psalm/actions/runs/46414739081) |
| [`618ca49c75`](https://github.com/vimeo/psalm/commit/618ca49c75d3fd828e58ee76f166329bb56794e7) → [`57b980e3d9`](https://github.com/vimeo/psalm/commit/57b980e3d9fa2266bc0848db1c6543a13a1c8b0c) | 1458 | -12.0 % / -2.4 % | +13.3 % / -7.3 % | 1113 | [run](https://github.com/orklah/psalm/actions/runs/46410626062) |
| [`d587ee474c`](https://github.com/vimeo/psalm/commit/d587ee474cc48d76e2ca595fadc963cb0f84a604) → [`feca249d5d`](https://github.com/vimeo/psalm/commit/feca249d5d1da4000b7cdfce2500737f4c9eecb8) | 16 | +0.0 % / +0.0 % | -0.0 % / -0.7 % | 13 | [run](https://github.com/orklah/psalm/actions/runs/46409276848) |
| [`49a8baef0a`](https://github.com/vimeo/psalm/commit/49a8baef0a907bfaeb399a19e2dfa7341d2aaae8) → [`95662739df`](https://github.com/vimeo/psalm/commit/95662739dfceaf2cb3e1797ea8cf4de0543c0634) | 16 | +0.1 % / +0.0 % | +0.1 % / -0.5 % | 13 | [run](https://github.com/orklah/psalm/actions/runs/46408290434) |
| [`e3250d13ba`](https://github.com/vimeo/psalm/commit/e3250d13bab421024b36c842676a8cf2f2ab2dde) → [`6ac6a2ac55`](https://github.com/vimeo/psalm/commit/6ac6a2ac55703efe180026d470a942a4d422caf9) | 8 | +0.0 % / +0.0 % | +0.2 % / -0.1 % | 7 | [run](https://github.com/orklah/psalm/actions/runs/46399889582) |
| [`201dea0fc5`](https://github.com/vimeo/psalm/commit/201dea0fc5863859871c0d46f86e0e9e167974d8) → [`c55cedc048`](https://github.com/vimeo/psalm/commit/c55cedc048aa9f2e8add0a6e4fd2754265f2837c) | 149 | +0.8 % / +0.5 % | +5.9 % / +1.2 % | 118 | [run](https://github.com/orklah/psalm/actions/runs/46378484078) |
| [`201dea0fc5`](https://github.com/vimeo/psalm/commit/201dea0fc5863859871c0d46f86e0e9e167974d8) → [`c55cedc048`](https://github.com/vimeo/psalm/commit/c55cedc048aa9f2e8add0a6e4fd2754265f2837c) | 149 | -0.1 % / +0.5 % | +4.8 % / +1.2 % | 118 | [run](https://github.com/orklah/psalm/actions/runs/46377730867) |
| [`11ded6cb8d`](https://github.com/vimeo/psalm/commit/11ded6cb8dae91ced2889895a9ae4231ec178cc2) → [`9028ade768`](https://github.com/vimeo/psalm/commit/9028ade7688169cce5acae0489a9caa3fbe1c45c) | 2 | +0.1 % / +0.0 % | +0.0 % / +0.0 % | 2 | [run](https://github.com/orklah/psalm/actions/runs/46376931009) |
| [`11ded6cb8d`](https://github.com/vimeo/psalm/commit/11ded6cb8dae91ced2889895a9ae4231ec178cc2) → [`9028ade768`](https://github.com/vimeo/psalm/commit/9028ade7688169cce5acae0489a9caa3fbe1c45c) | 2 | +0.1 % / +0.0 % | +0.5 % / +0.0 % | 2 | [run](https://github.com/orklah/psalm/actions/runs/46376157873) |
| [`950f674bec`](https://github.com/vimeo/psalm/commit/950f674becb4d3e8d6165bd01a6c066d597b4747) → [`11ded6cb8d`](https://github.com/vimeo/psalm/commit/11ded6cb8dae91ced2889895a9ae4231ec178cc2) | 68 | -6.9 % / +0.0 % | -9.1 % / +1.1 % | 51 | [run](https://github.com/orklah/psalm/actions/runs/46375412015) |
| [`950f674bec`](https://github.com/vimeo/psalm/commit/950f674becb4d3e8d6165bd01a6c066d597b4747) → [`11ded6cb8d`](https://github.com/vimeo/psalm/commit/11ded6cb8dae91ced2889895a9ae4231ec178cc2) | 68 | -6.9 % / +0.0 % | -8.6 % / +1.1 % | 51 | [run](https://github.com/orklah/psalm/actions/runs/46374638111) |
| [`9e0d0f88bc`](https://github.com/vimeo/psalm/commit/9e0d0f88bc0a4233357a9aeb4b32da060644e196) → [`854cda3591`](https://github.com/vimeo/psalm/commit/854cda359122cfbbb2851e1151595d3bf8706ab1) | 86 | +0.6 % / +0.2 % | +2.6 % / +2.0 % | 64 | [run](https://github.com/orklah/psalm/actions/runs/46373984905) |
| [`9e0d0f88bc`](https://github.com/vimeo/psalm/commit/9e0d0f88bc0a4233357a9aeb4b32da060644e196) → [`854cda3591`](https://github.com/vimeo/psalm/commit/854cda359122cfbbb2851e1151595d3bf8706ab1) | 86 | +0.6 % / +0.2 % | +3.3 % / +2.0 % | 64 | [run](https://github.com/orklah/psalm/actions/runs/46373201847) |
| [`42482e049d`](https://github.com/vimeo/psalm/commit/42482e049dd4d18476529bc0333528fd970c98bc) → [`4b13e50d24`](https://github.com/vimeo/psalm/commit/4b13e50d247647ce1fb4db6da00965636f7e0dec) | 8 | +0.5 % / +0.0 % | +1.7 % / +0.0 % | 7 | [run](https://github.com/orklah/psalm/actions/runs/46366676959) |
| [`4469b8569d`](https://github.com/vimeo/psalm/commit/4469b8569d7ecf713b034da6bc71583e7781fa6e) → [`19e31003a1`](https://github.com/vimeo/psalm/commit/19e31003a14ba1c117286e522f1fc095750b88e6) | 64 | +0.1 % / +0.0 % | +0.7 % / -2.3 % | 48 | [run](https://github.com/orklah/psalm/actions/runs/46364795564) |
| [`d5a5596080`](https://github.com/vimeo/psalm/commit/d5a5596080751f0d94e748491362879e23056a7e) → [`b36a22dc3d`](https://github.com/vimeo/psalm/commit/b36a22dc3dcae086078a0e53d4fd237f9aeaf52a) | 64 | +0.2 % / +0.0 % | +1.3 % / +0.2 % | 47 | [run](https://github.com/orklah/psalm/actions/runs/46362736850) |
| [`dd5ef7f5bb`](https://github.com/vimeo/psalm/commit/dd5ef7f5bb2ddabbebf7a7e2a5c506c08c5f4325) → [`d20aa0f408`](https://github.com/vimeo/psalm/commit/d20aa0f40831f0d470a10205d83c409d9e5bbe5b) | 8 | +0.1 % / +0.0 % | -0.0 % / +0.0 % | 8 | [run](https://github.com/orklah/psalm/actions/runs/46357402597) |
| [`177a64989e`](https://github.com/vimeo/psalm/commit/177a64989e46de4434da1eb6492178d75e70fa83) → [`f1521c1712`](https://github.com/vimeo/psalm/commit/f1521c1712fe068239c2159202df66d3c8e0d628) | 32 | +0.8 % / +0.5 % | +1.1 % / +0.5 % | 25 | [run](https://github.com/orklah/psalm/actions/runs/46354070787) |
| [`c2994e8cb1`](https://github.com/vimeo/psalm/commit/c2994e8cb18ad2ed532d72e4b95eb969639d5af3) → [`b72246d45c`](https://github.com/vimeo/psalm/commit/b72246d45c0cd26746728f4dfe8737650f10177a) | 32 | +0.1 % / +0.0 % | +0.9 % / -0.4 % | 24 | [run](https://github.com/orklah/psalm/actions/runs/46347951995) |
| [`c216732b91`](https://github.com/vimeo/psalm/commit/c216732b918c01d278ddd7102aba8ead89fcf73e) → [`0f412b3bb6`](https://github.com/vimeo/psalm/commit/0f412b3bb6f8c05b70d030acbd244b16ee295d95) | 8 | +0.0 % / +0.0 % | -0.2 % / -0.1 % | 6 | [run](https://github.com/orklah/psalm/actions/runs/46346347070) |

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
| [#13824](https://github.com/vimeo/psalm/pull/13824) | 2026-11-15 | Apply loop conditions only where they hold | -0.0 % | -0.0 % | wordpress +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46416420579) |
| [#15119](https://github.com/vimeo/psalm/pull/15119) | 2026-11-26 | Locate docblock issues on the tag's line when the node has no doc com… | -0.0 % | -0.4 % | amphp-amp -0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46400748563) |
| [`fa80ab542b`](https://github.com/vimeo/psalm/commit/fa80ab542b28cb269a9bda6b3f48f1af4e8f49d5) | 2026-11-25 | Update the files composer build generates | -0.0 % | +0.3 % | doctrine-orm +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46231574514) |
| [`c40495e6db`](https://github.com/vimeo/psalm/commit/c40495e6dbde08a028f846f6a88670ae8fba2142) | 2026-11-30 | Perf: Tokenize type names in runs (#15473) | -0.0 % | +0.1 % | laravel -0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46405614841) |
| [`6f56332ec9`](https://github.com/vimeo/psalm/commit/6f56332ec9761080b9c17aee40badde56e4d5727) | 2026-11-26 | Skip the narrowed-variable check for variables that don't mention it … | -0.0 % | -1.3 % | guzzle-promises +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46351347267) |
| [#12547](https://github.com/vimeo/psalm/pull/12547) | 2026-11-13 | Fix: method with an unknown parameter class is analysed when its file… | -0.0 % | +0.5 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46216517854) |
| [#14039](https://github.com/vimeo/psalm/pull/14039) | 2026-11-17 | Keep a mixed variable mixed after an if that only wrote its offsets | -0.0 % | +0.3 % | drupal +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46394065899) |
| [`e11ccdbe3e`](https://github.com/vimeo/psalm/commit/e11ccdbe3edab93053e15688f8220af91d15853d) | 2026-11-30 | Avoid copying unchanged tokens during type qualification (#15472) | -0.0 % | +0.2 % | doctrine-orm +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46402802835) |
| [#15215](https://github.com/vimeo/psalm/pull/15215) | 2026-11-27 | Keep static intersections bound to their receiver | -0.0 % | -1.4 % | phpunit +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46296378681) |
| [`cd2b9e31a7`](https://github.com/vimeo/psalm/commit/cd2b9e31a709d493cd7545c91eacdb5c9eddb1ea) | 2026-11-30 | perf(type-parser): remove the parse tree destructor #0 (#15471) | -0.0 % | -0.9 % | doctrine-orm +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46401818308) |
| [#15424](https://github.com/vimeo/psalm/pull/15424) | 2026-11-29 | fix(reconciler): an optional object shape property may stay unset aft… | -0.0 % | -0.4 % | php-parser +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46324404102) |
| [#14593](https://github.com/vimeo/psalm/pull/14593) | 2026-11-24 | fix(constants): a class constant fetched on a variable of several cla… | -0.0 % | -0.5 % | tempest +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46255370560) |

## Plus fortes hausses de temps

| Étape | Date | Sujet | Mémoire | Temps | Pire projet (mémoire) | Mesures |
|---|---|---|---|---|---|---|
| [#13536](https://github.com/vimeo/psalm/pull/13536) | 2026-11-13 | [7.x] Keep taint graph nodes as compact rows: worker results ~600 MB … | -4.2 % | +4.2 % | webmozarts-assert +1.2 % | [1](https://github.com/orklah/psalm/actions/runs/46199173542) [2](https://github.com/orklah/psalm/actions/runs/46199587894) [3](https://github.com/orklah/psalm/actions/runs/46217627295) |
| [#14400](https://github.com/vimeo/psalm/pull/14400) | 2026-11-20 | Report escaped values placed where their escaping doesn't protect them | +0.1 % | +3.2 % | webmozarts-assert +0.4 % | [1](https://github.com/orklah/psalm/actions/runs/46338717844) [2](https://github.com/orklah/psalm/actions/runs/46369189075) [3](https://github.com/orklah/psalm/actions/runs/46370038690) |
| [#14994](https://github.com/vimeo/psalm/pull/14994) | 2026-11-25 | Fix the template a class-string<T>\|T parameter binds from a class str… | +0.0 % | +1.5 % | doctrine-orm +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46280881331) |
| [#14167](https://github.com/vimeo/psalm/pull/14167) | 2026-11-19 | Forget the memoized results of the methods of an object when one of i… | +0.0 % | +1.2 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46315125456) |
| [#14450](https://github.com/vimeo/psalm/pull/14450) | 2026-11-23 | fix(loops): a property read in a loop feeds the property assigned fro… | +0.0 % | +1.1 % | wordpress +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46425081837) |
| [#14683](https://github.com/vimeo/psalm/pull/14683) | 2026-11-23 | Report the extensions the PHP 8.6 stub image doesn't build yet | +0.4 % | +1.0 % | amphp-amp +1.8 % | [1](https://github.com/orklah/psalm/actions/runs/46394869801) |
| [#14456](https://github.com/vimeo/psalm/pull/14456) | 2026-11-24 | fix(loops): a break that forgot a narrowed property or offset forgets… | +0.0 % | +1.0 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46236174273) |
| [#12827](https://github.com/vimeo/psalm/pull/12827) | 2026-11-08 | fix(properties): a property typed with an imported alias is invariant… | +0.0 % | +0.8 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46260287447) |
| [#15235](https://github.com/vimeo/psalm/pull/15235) | 2026-11-29 | Read more PHPDoc forms (constant masks with *, self:: and static:: in… | +0.0 % | +0.8 % | php-parser +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46213814152) |
| [#15214](https://github.com/vimeo/psalm/pull/15214) | 2026-11-27 | Keep checking a method template's bound against an argument built in … | +0.0 % | +0.7 % | phpunit +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46423392902) |
| [#13191](https://github.com/vimeo/psalm/pull/13191) | 2026-11-14 | fix(call): do not crash on a method call on a variable typed with an … | +0.0 % | +0.7 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46282050227) |
| [#14041](https://github.com/vimeo/psalm/pull/14041) | 2026-11-17 | Narrow key-of<T> and value-of<T> through type checks instead of repor… | +0.0 % | +0.6 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46383291637) |
| [#14425](https://github.com/vimeo/psalm/pull/14425) | 2026-11-22 | fix(combiner): a non-empty array and a Traversable are not combined i… | +0.0 % | +0.6 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46364099378) |
| [#13950](https://github.com/vimeo/psalm/pull/13950) | 2026-11-16 | Narrow loop counters with the exit condition and inc/dec conditions | +0.0 % | +0.6 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46362209314) |
| [#13703](https://github.com/vimeo/psalm/pull/13703) | 2026-11-14 | fix(properties): a class extending a universal object crate keeps the… | +0.0 % | +0.6 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46353463682) |

## Dernières mesures

| Date (UTC) | Type | Base → head | Mémoire | Temps | Verdict | Run |
|---|---|---|---|---|---|---|
| 2026-11-30 13:17:41 | step (inside an unexplained span) | [`9ab48b4a5b`](https://github.com/vimeo/psalm/commit/9ab48b4a5b24f574855d191bba8680d1a4ce3a8d) → [`aee2445504`](https://github.com/vimeo/psalm/commit/aee2445504771c07ad5efeadae1a14da38422021) | +0.0 % | +0.2 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46425873086) |
| 2026-11-30 13:11:20 | step (inside an unexplained span) | [`6a563708a5`](https://github.com/vimeo/psalm/commit/6a563708a5fd4171f341d1593e575f646a2042e4) → [`b5ea40db59`](https://github.com/vimeo/psalm/commit/b5ea40db593f3acc7a4a20cc1a9bd338ce3bd405) | +0.0 % | +1.1 % | warn | [run](https://github.com/orklah/psalm/actions/runs/46425081837) |
| 2026-11-30 13:06:35 | step (random unmeasured step) | [`ac725a372e`](https://github.com/vimeo/psalm/commit/ac725a372e399014663a0a9c0c3c4959f71f62ac) → [`80819e6237`](https://github.com/vimeo/psalm/commit/80819e62371567d13bdce85dbe946eae3be18a86) | +0.0 % | +0.2 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46424184844) |
| 2026-11-30 13:01:09 | step (random unmeasured step) | [`160cec9d0f`](https://github.com/vimeo/psalm/commit/160cec9d0ff809efaa65b6ebdf1833e076ba8a00) → [`a9b97c8c54`](https://github.com/vimeo/psalm/commit/a9b97c8c54677819c382dda9aa207c5634b5e46e) | +0.0 % | +0.7 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46423392902) |
| 2026-11-30 12:56:09 | step (random unmeasured step) | [`d1a385634e`](https://github.com/vimeo/psalm/commit/d1a385634e9ddc9e9d8d25160f2f8bed072f8083) → [`98fcf27d29`](https://github.com/vimeo/psalm/commit/98fcf27d29373b8ab76c59e199a09208dae115c6) | +0.0 % | +0.0 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46422507211) |
| 2026-11-30 12:50:31 | aa (same commit on both sides (noise)) | [`0fa0a6096d`](https://github.com/vimeo/psalm/commit/0fa0a6096d51c61c9bbed1c3e5c99844b24ad2ee) → [`0fa0a6096d`](https://github.com/vimeo/psalm/commit/0fa0a6096d51c61c9bbed1c3e5c99844b24ad2ee) | +0.0 % | +0.3 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46421663505) |
| 2026-11-30 12:45:15 | step (random unmeasured step) | [`6e046bdd69`](https://github.com/vimeo/psalm/commit/6e046bdd696bb39de9f30af9654fc1fb67a517bb) → [`c73985308e`](https://github.com/vimeo/psalm/commit/c73985308eaa5e9431ccc4e168e160c0d70b210c) | +0.0 % | -0.1 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46420934544) |
| 2026-11-30 12:40:41 | step (inside an unexplained span) | [`e1c97f3365`](https://github.com/vimeo/psalm/commit/e1c97f3365c0856483922cdbe30f3cd40c6f19da) → [`821d1a23af`](https://github.com/vimeo/psalm/commit/821d1a23af03eac70ba189495021087392a1a29b) | +0.0 % | -0.8 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46420032693) |
| 2026-11-30 12:35:00 | step (inside an unexplained span) | [`56645ccb44`](https://github.com/vimeo/psalm/commit/56645ccb44256475ac810d4c9f29f3250ac45500) → [`7958161824`](https://github.com/vimeo/psalm/commit/7958161824cb1e741b5785d73e9d614546ba490c) | +0.0 % | -0.3 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46419140174) |
| 2026-11-30 12:29:25 | step (random unmeasured step) | [`107a42d1ca`](https://github.com/vimeo/psalm/commit/107a42d1ca5c744c8d0849d6f07506d98b476bdb) → [`37dbb73e6b`](https://github.com/vimeo/psalm/commit/37dbb73e6b828caf2a15c029fe4d0da9fc6fa2f1) | -0.0 % | +0.1 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46418145325) |
| 2026-11-30 12:23:15 | step (inside an unexplained span) | [`8d3ca2036c`](https://github.com/vimeo/psalm/commit/8d3ca2036ca89ee271e1fd288e34a8f9d1c038ae) → [`5ab5bd8eec`](https://github.com/vimeo/psalm/commit/5ab5bd8eecf024ebf94edde82d4525d0891c195b) | -0.0 % | +0.1 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46417389920) |
| 2026-11-30 12:18:38 | step (random unmeasured step) | [`2e690f3f1c`](https://github.com/vimeo/psalm/commit/2e690f3f1c3717ec655bf8af6203da2eabdab871) → [`b38e3aac28`](https://github.com/vimeo/psalm/commit/b38e3aac288d14c79beaeb33e1ee2d0764fc187c) | -0.0 % | -0.0 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46416420579) |
| 2026-11-30 12:12:38 | step (random unmeasured step) | [`8db2487e9c`](https://github.com/vimeo/psalm/commit/8db2487e9c0b155edbc495e03198173cfb87c691) → [`58aa90687e`](https://github.com/vimeo/psalm/commit/58aa90687e0b53120f5ff88aedd5afa9d640f6bb) | -0.0 % | +0.1 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46415692682) |
| 2026-11-30 12:08:09 | span (8 steps) | [`552ec0d66a`](https://github.com/vimeo/psalm/commit/552ec0d66a2bf3083e93f1b14ce243ec47cd0a35) → [`c2ce1af8db`](https://github.com/vimeo/psalm/commit/c2ce1af8db6d73cf8b11bc2d05ec0d85b9e5de2a) | +0.0 % | -0.1 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46414739081) |
| 2026-11-30 12:02:06 | control (repeat a measured step) | [`8d69a6dc09`](https://github.com/vimeo/psalm/commit/8d69a6dc097028674a448772ee40fff527b70f67) → [`84ba1bae0a`](https://github.com/vimeo/psalm/commit/84ba1bae0ade932bf0af1cb4253a84585151eb29) | -0.0 % | -0.3 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46413948911) |
| 2026-11-30 11:56:56 | step (random unmeasured step) | [`099bbc2b42`](https://github.com/vimeo/psalm/commit/099bbc2b42a460dc84573baccfb3ba571c9851f5) → [`5fa1828350`](https://github.com/vimeo/psalm/commit/5fa18283509d1742adf0a43c9a2c65e4ede6bada) | +0.0 % | -0.4 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46413043224) |
| 2026-11-30 11:50:52 | step (random unmeasured step) | [`b0cb649e7f`](https://github.com/vimeo/psalm/commit/b0cb649e7fa89a520a020a5274dd1d1d33193c95) → [`37f2b05c61`](https://github.com/vimeo/psalm/commit/37f2b05c61c849b5c7ccf610af3838bb5651c22b) | +0.0 % | -0.8 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46412266398) |
| 2026-11-30 11:45:41 | span (since 7.0.0) | [`618ca49c75`](https://github.com/vimeo/psalm/commit/618ca49c75d3fd828e58ee76f166329bb56794e7) → [`57b980e3d9`](https://github.com/vimeo/psalm/commit/57b980e3d9fa2266bc0848db1c6543a13a1c8b0c) | -12.0 % | +13.3 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46410626062) |
| 2026-11-30 11:34:47 | step (random unmeasured step) | [`2863c1f6f7`](https://github.com/vimeo/psalm/commit/2863c1f6f741b1dc1cd486e29b63d3028d55b73a) → [`b342ca87f9`](https://github.com/vimeo/psalm/commit/b342ca87f9f40b5fda23f35290f55a1a113e4068) | +0.0 % | -0.6 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46410005599) |
| 2026-11-30 11:30:42 | span (16 steps) | [`d587ee474c`](https://github.com/vimeo/psalm/commit/d587ee474cc48d76e2ca595fadc963cb0f84a604) → [`feca249d5d`](https://github.com/vimeo/psalm/commit/feca249d5d1da4000b7cdfce2500737f4c9eecb8) | +0.0 % | -0.0 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46409276848) |

<!-- generated:end -->
