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

_Mis à jour le 2026-12-01 09:43 UTC — 600 mesures, 442/1429 étapes pertinentes mesurées (1492 étapes depuis `7.0.0`, jusqu’à [`0c625623ad`](https://github.com/vimeo/psalm/commit/0c625623ad8c02d35370cce35286f8e460de4fd2))._

Bruit mesuré (A/A, 13 mesures) : écart-type 0.00 % en mémoire, 0.40 % en temps.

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
    x-axis ["11-02", "11-03", "11-04", "11-05", "11-06", "11-07", "11-08", "11-09", "11-10", "11-11", "11-12", "11-13", "11-14", "11-15", "11-16", "11-17", "11-18", "11-19", "11-20", "11-21", "11-22", "11-23", "11-24", "11-25", "11-26", "11-27", "11-28", "11-29", "11-30", "12-01"]
    y-axis "%"
    line [0, 0.01, 0.01, 0.02, 0.05, 0.19, 0.29, 0.33, 0.33, 0.35, 0.35, -3.84, -3.73, -3.73, -3.67, -3.66, -3.45, -3.24, -3.1, -3.09, -2.97, -2.4, -2.35, -1.84, -1.8, -1.67, -1.65, -1.66, -1.54, -1.54]
```

```mermaid
xychart-beta
    title "Temps cumulé depuis 7.0.0 (%)"
    x-axis ["11-02", "11-03", "11-04", "11-05", "11-06", "11-07", "11-08", "11-09", "11-10", "11-11", "11-12", "11-13", "11-14", "11-15", "11-16", "11-17", "11-18", "11-19", "11-20", "11-21", "11-22", "11-23", "11-24", "11-25", "11-26", "11-27", "11-28", "11-29", "11-30", "12-01"]
    y-axis "%"
    line [0.01, 0.24, -0.17, 0.64, -0.11, 0.19, -2.94, -3.84, -3.32, -5.1, -6.03, -4.99, -8.24, -7.72, -9.84, -9.92, -10.7, -8.75, -7.05, -6.46, -7.14, -7.62, -5.03, -4.79, -6.61, -4.84, -5.25, -6.15, -7.46, -7.12]
```

| Projet | Ref | Mémoire cumulée | Temps cumulé | Étapes |
|---|---|---|---|---|
| amphp-amp | `73c38b323f` | +3.7 % | -39.2 % | 442 |
| doctrine-orm | `4487f85040` | -6.1 % | +3.1 % | 442 |
| drupal | `2d587c5351` | -3.3 % | -11.3 % | 439 |
| guzzle-promises | `094d0ec418` | +2.8 % | -0.1 % | 442 |
| laravel | `1449bf2410` | +0.0 % | -39.8 % | 439 |
| monolog | `d7059e4c69` | -3.1 % | +14.0 % | 442 |
| php-parser | `9e33da9553` | -1.6 % | -12.3 % | 439 |
| phpunit | `4821376960` | -3.2 % | +17.2 % | 442 |
| psl | `f537759b58` | -1.6 % | +5.8 % | 439 |
| symfony | `bf87b9fa8f` | -6.5 % | +4.9 % | 432 |
| tempest | `8fe1705c91` | +0.4 % | -12.7 % | 439 |
| webmozarts-assert | `8a163706bb` | +6.1 % | -42.2 % | 442 |
| wordpress | `97382397b2` | -7.2 % | +65.6 % | 439 |

## Spans

Mesure directe d’un intervalle, comparée à la somme des étapes mesurées dedans. Un écart au-delà de 1 % (mémoire) ou 5 % (temps) fait mesurer en priorité ses étapes non mesurées.

| Base → head | Étapes | Mémoire (span / étapes) | Temps (span / étapes) | Non mesurées | Run |
|---|---|---|---|---|---|
| [`4a3bbf4a76`](https://github.com/vimeo/psalm/commit/4a3bbf4a764d2563e738f6c22389e2cef7cd72dd) → [`805b1920d8`](https://github.com/vimeo/psalm/commit/805b1920d8eb7ffeaba7e1b39ddf0d0f187510ff) | 32 | +0.1 % / +0.0 % | +1.4 % / -1.3 % | 24 | [run](https://github.com/orklah/psalm/actions/runs/46616293409) |
| [`1fd62d25f7`](https://github.com/vimeo/psalm/commit/1fd62d25f7ee43fe823ae51a95c0ec3031faff1a) → [`c36a5d5ff3`](https://github.com/vimeo/psalm/commit/c36a5d5ff34315f579c24771472fa1a2b638e461) | 8 | -0.0 % / +0.0 % | -1.3 % / -0.8 % | 6 | [run](https://github.com/orklah/psalm/actions/runs/46611866340) |
| [`d792a9bca4`](https://github.com/vimeo/psalm/commit/d792a9bca46bbe0ee22fbc4dd819a453fcdd11dc) → [`52ec8ca364`](https://github.com/vimeo/psalm/commit/52ec8ca36495612d02b93d08fea5731f6205cf67) | 16 | +0.1 % / +0.0 % | +0.7 % / -0.1 % | 13 | [run](https://github.com/orklah/psalm/actions/runs/46610825205) |
| [`96ac8e649c`](https://github.com/vimeo/psalm/commit/96ac8e649cd99da45ed06c860d06b7be5acc2a27) → [`5f2d5c512f`](https://github.com/vimeo/psalm/commit/5f2d5c512fbe47d90148e1ed2efd0c390b9087aa) | 64 | +0.1 % / -0.0 % | +1.1 % / -1.2 % | 43 | [run](https://github.com/orklah/psalm/actions/runs/46587828280) |
| [`3c8355302c`](https://github.com/vimeo/psalm/commit/3c8355302c1f002dbbc7fb1a2d41f8571337f4d7) → [`6248f70bfc`](https://github.com/vimeo/psalm/commit/6248f70bfc06b353ec450cc43e12d94ec4f788e7) | 16 | +0.1 % / +0.0 % | +0.7 % / -1.0 % | 13 | [run](https://github.com/orklah/psalm/actions/runs/46586488189) |
| [`9fbf3e0272`](https://github.com/vimeo/psalm/commit/9fbf3e0272f0f2dec4771149e618c0a86b9b5644) → [`e141f40d40`](https://github.com/vimeo/psalm/commit/e141f40d40d27ace40387afa8b276006ec11d9ff) | 64 | +0.1 % / +0.1 % | +0.5 % / -0.9 % | 46 | [run](https://github.com/orklah/psalm/actions/runs/46584726621) |
| [`cc638e94f3`](https://github.com/vimeo/psalm/commit/cc638e94f3cadabe928a9908334ec09148ccf3e9) → [`805678eec3`](https://github.com/vimeo/psalm/commit/805678eec35e0a1ddf4b3adb4ea7be52324628a6) | 32 | +0.5 % / +0.2 % | +1.9 % / -0.4 % | 23 | [run](https://github.com/orklah/psalm/actions/runs/46578854169) |
| [`5b51a862c1`](https://github.com/vimeo/psalm/commit/5b51a862c10abb47ed2d3555d560efc627f5fb0b) → [`335580662c`](https://github.com/vimeo/psalm/commit/335580662c07e6147a8788b167785e9a07b94636) | 64 | -3.0 % / +0.1 % | -4.7 % / -1.7 % | 44 | [run](https://github.com/orklah/psalm/actions/runs/46577256325) |
| [`2993237fa4`](https://github.com/vimeo/psalm/commit/2993237fa42b7798cf3dfe1c29e044fdbade205c) → [`4f957459f9`](https://github.com/vimeo/psalm/commit/4f957459f96d7c1ba93eddc68938ef103acb029a) | 32 | +0.1 % / +0.0 % | +1.6 % / +0.3 % | 25 | [run](https://github.com/orklah/psalm/actions/runs/46570765372) |
| [`434758f983`](https://github.com/vimeo/psalm/commit/434758f9832adbf267452c3b95c8a2e3536da0b7) → [`8b0c12394e`](https://github.com/vimeo/psalm/commit/8b0c12394e588fc73748234b6802049fa2ba0500) | 8 | +0.0 % / +0.0 % | +0.0 % / -1.3 % | 4 | [run](https://github.com/orklah/psalm/actions/runs/46568132104) |
| [`637a960b6f`](https://github.com/vimeo/psalm/commit/637a960b6f08faa5c3dd1fa23162e00fc4a1093c) → [`cb5f90344e`](https://github.com/vimeo/psalm/commit/cb5f90344ebe258e003a3b9ec9d2ae2a4f838d5b) | 8 | -0.0 % / -0.0 % | -0.0 % / -0.2 % | 6 | [run](https://github.com/orklah/psalm/actions/runs/46558707244) |
| [`c7971d9557`](https://github.com/vimeo/psalm/commit/c7971d9557583a004255053c66acac419d5f5370) → [`8d3ca2036c`](https://github.com/vimeo/psalm/commit/8d3ca2036ca89ee271e1fd288e34a8f9d1c038ae) | 32 | +0.1 % / +0.0 % | +1.1 % / -0.6 % | 23 | [run](https://github.com/orklah/psalm/actions/runs/46555147006) |
| [`81acf71bc7`](https://github.com/vimeo/psalm/commit/81acf71bc7acf653585a288137b69505548cc9c9) → [`472dc11acf`](https://github.com/vimeo/psalm/commit/472dc11acf181497607d1b7ea55cabf0d6d7dc5d) | 16 | -3.1 % / +0.0 % | -1.8 % / -0.5 % | 11 | [run](https://github.com/orklah/psalm/actions/runs/46553723819) |
| [`8033ab13b4`](https://github.com/vimeo/psalm/commit/8033ab13b4e496324b5b107a1a9dbf9acc950879) → [`7ca2302935`](https://github.com/vimeo/psalm/commit/7ca230293577ed0dc76c239688b3e912608464a9) | 16 | +0.0 % / +0.0 % | -0.7 % / -0.8 % | 10 | [run](https://github.com/orklah/psalm/actions/runs/46538481515) |
| [`6b38ec2c65`](https://github.com/vimeo/psalm/commit/6b38ec2c653d4cb6b19e36e69a21b1256080cf7c) → [`27a59df3eb`](https://github.com/vimeo/psalm/commit/27a59df3ebf21fff9425c4d4c5ed168e93cb90d6) | 64 | +0.1 % / +0.0 % | +0.8 % / -0.6 % | 52 | [run](https://github.com/orklah/psalm/actions/runs/46536810282) |
| [`d4779facdd`](https://github.com/vimeo/psalm/commit/d4779facddcfec9d35746a465bf38a8792f09f04) → [`58aa90687e`](https://github.com/vimeo/psalm/commit/58aa90687e0b53120f5ff88aedd5afa9d640f6bb) | 8 | +0.0 % / -0.0 % | -0.3 % / +0.0 % | 5 | [run](https://github.com/orklah/psalm/actions/runs/46521061042) |
| [`014b81bdf8`](https://github.com/vimeo/psalm/commit/014b81bdf85be92330da6ac1617af10d00669639) → [`b342ca87f9`](https://github.com/vimeo/psalm/commit/b342ca87f9f40b5fda23f35290f55a1a113e4068) | 8 | +0.0 % / +0.0 % | -0.8 % / -0.1 % | 4 | [run](https://github.com/orklah/psalm/actions/runs/46520246595) |
| [`fce0108542`](https://github.com/vimeo/psalm/commit/fce01085428c460f336521acd37711362a79c8e3) → [`32b410c2e6`](https://github.com/vimeo/psalm/commit/32b410c2e60dbb565dc523c829f2f66293bda6f0) | 32 | +0.1 % / +0.0 % | +0.3 % / -0.3 % | 24 | [run](https://github.com/orklah/psalm/actions/runs/46519316659) |
| [`618ca49c75`](https://github.com/vimeo/psalm/commit/618ca49c75d3fd828e58ee76f166329bb56794e7) → [`be91d660c7`](https://github.com/vimeo/psalm/commit/be91d660c7a8ac29636d493b3ea5480b1c67e9ca) | 1471 | -12.0 % / -1.6 % | +14.8 % / -7.9 % | 987 | [run](https://github.com/orklah/psalm/actions/runs/46503056223) |
| [`618ca49c75`](https://github.com/vimeo/psalm/commit/618ca49c75d3fd828e58ee76f166329bb56794e7) → [`6352f8ca3d`](https://github.com/vimeo/psalm/commit/6352f8ca3d815176abbc7f8c56fe12dbd6a47bae) | 1468 | -12.0 % / -1.6 % | +15.5 % / -7.8 % | 987 | [run](https://github.com/orklah/psalm/actions/runs/46489487472) |

## Plus fortes hausses de mémoire

| Étape | Date | Sujet | Mémoire | Temps | Pire projet (mémoire) | Mesures |
|---|---|---|---|---|---|---|
| [#13539](https://github.com/vimeo/psalm/pull/13539) | 2026-11-25 | [7.x] Report taint flows after the resolution's fixed point: resoluti… | +0.5 % | -0.1 % | drupal +2.9 % | [1](https://github.com/orklah/psalm/actions/runs/46203573357) [2](https://github.com/orklah/psalm/actions/runs/46203973505) |
| [#14683](https://github.com/vimeo/psalm/pull/14683) | 2026-11-23 | Report the extensions the PHP 8.6 stub image doesn't build yet | +0.4 % | +1.0 % | amphp-amp +1.8 % | [1](https://github.com/orklah/psalm/actions/runs/46394869801) |
| [#14177](https://github.com/vimeo/psalm/pull/14177) | 2026-11-19 | Read a dynamic property as what the object holds under its name | +0.1 % | +0.4 % | laravel +1.1 % | [1](https://github.com/orklah/psalm/actions/runs/46349024820) |
| [#12921](https://github.com/vimeo/psalm/pull/12921) | 2026-11-07 | feat(stubs): substr of a non-empty-string from its start is non-empty | +0.1 % | +0.1 % | wordpress +1.5 % | [1](https://github.com/orklah/psalm/actions/runs/46563611884) |
| [#14598](https://github.com/vimeo/psalm/pull/14598) | 2026-11-22 | ⭐️ Support star projection `*` in generic type arguments | +0.1 % | +0.8 % | laravel +1.1 % | [1](https://github.com/orklah/psalm/actions/runs/46557948360) |
| [#13112](https://github.com/vimeo/psalm/pull/13112) | 2026-11-18 | fix(taint): link the arguments after the first one a variadic collect… | +0.1 % | -0.1 % | drupal +0.4 % | [1](https://github.com/orklah/psalm/actions/runs/46367331492) |
| [#15035](https://github.com/vimeo/psalm/pull/15035) | 2026-11-30 | fix(taint): an unpacked array of unknown shape keeps its taint in the… | +0.1 % | -0.5 % | symfony +1.1 % | [1](https://github.com/orklah/psalm/actions/runs/46513268023) |
| [#14400](https://github.com/vimeo/psalm/pull/14400) | 2026-11-20 | Report escaped values placed where their escaping doesn't protect them | +0.1 % | +3.2 % | webmozarts-assert +0.4 % | [1](https://github.com/orklah/psalm/actions/runs/46338717844) [2](https://github.com/orklah/psalm/actions/runs/46369189075) [3](https://github.com/orklah/psalm/actions/runs/46370038690) |
| [#14696](https://github.com/vimeo/psalm/pull/14696) | 2026-11-23 | Follow taint through the builtin parameters PHP 8.0 renamed, when ana… | +0.1 % | +0.7 % | wordpress +0.9 % | [1](https://github.com/orklah/psalm/actions/runs/46597154759) |
| [#14234](https://github.com/vimeo/psalm/pull/14234) | 2026-11-23 | Report the functions and classes of extensions composer.json doesn't … | +0.1 % | +0.2 % | amphp-amp +0.8 % | [1](https://github.com/orklah/psalm/actions/runs/46290536781) |
| [#14194](https://github.com/vimeo/psalm/pull/14194) | 2026-11-19 | Keep the arrays holding an item bound by reference in sync | +0.1 % | +0.3 % | wordpress +1.1 % | [1](https://github.com/orklah/psalm/actions/runs/46301888909) [2](https://github.com/orklah/psalm/actions/runs/46599350291) |
| [#13746](https://github.com/vimeo/psalm/pull/13746) | 2026-11-14 | Inherit the parent's @var type for a redeclared property without one | +0.1 % | -1.4 % | webmozarts-assert +0.2 % | [1](https://github.com/orklah/psalm/actions/runs/46252028674) |
| [#14067](https://github.com/vimeo/psalm/pull/14067) | 2026-11-18 | Taint what the preg_replace_callback() callback returns | +0.1 % | +0.4 % | laravel +0.2 % | [1](https://github.com/orklah/psalm/actions/runs/46589734133) [2](https://github.com/orklah/psalm/actions/runs/46618160740) |
| [#15046](https://github.com/vimeo/psalm/pull/15046) | 2026-11-27 | fix(purity): calling a closure that may write properties forgets memo… | +0.1 % | -0.1 % | php-parser +0.1 % | [1](https://github.com/orklah/psalm/actions/runs/46552231799) |
| [`e765869f71`](https://github.com/vimeo/psalm/commit/e765869f71f6874c51aa7c8f77c797dfc8632602) | 2026-11-25 | Merge remote-tracking branch 'origin/6.x' | +0.1 % | +0.1 % | guzzle-promises +0.3 % | [1](https://github.com/orklah/psalm/actions/runs/46303467819) |

## Plus fortes baisses de mémoire

| Étape | Date | Sujet | Mémoire | Temps | Pire projet (mémoire) | Mesures |
|---|---|---|---|---|---|---|
| [#13536](https://github.com/vimeo/psalm/pull/13536) | 2026-11-13 | [7.x] Keep taint graph nodes as compact rows: worker results ~600 MB … | -4.2 % | +4.2 % | webmozarts-assert +1.2 % | [1](https://github.com/orklah/psalm/actions/runs/46199173542) [2](https://github.com/orklah/psalm/actions/runs/46199587894) [3](https://github.com/orklah/psalm/actions/runs/46217627295) |
| [#14979](https://github.com/vimeo/psalm/pull/14979) | 2026-11-25 | fix(taint): an unpacked element no longer taints the parameter of ano… | -0.1 % | +0.2 % | psl +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46279923400) |
| [#13651](https://github.com/vimeo/psalm/pull/13651) | 2026-11-19 | Report a sink of a variadic parameter once for an argument after its … | -0.1 % | -0.0 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46329465177) |
| [#13824](https://github.com/vimeo/psalm/pull/13824) | 2026-11-15 | Apply loop conditions only where they hold | -0.0 % | -0.0 % | wordpress +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46416420579) |
| [#15119](https://github.com/vimeo/psalm/pull/15119) | 2026-11-26 | Locate docblock issues on the tag's line when the node has no doc com… | -0.0 % | -0.4 % | amphp-amp -0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46400748563) |
| [`fa80ab542b`](https://github.com/vimeo/psalm/commit/fa80ab542b28cb269a9bda6b3f48f1af4e8f49d5) | 2026-11-25 | Update the files composer build generates | -0.0 % | +0.3 % | doctrine-orm +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46231574514) |
| [#13240](https://github.com/vimeo/psalm/pull/13240) | 2026-11-13 | Perf: analyse an inherited constructor once per subclass (-5 to -9 % … | -0.0 % | -2.7 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46571435894) |
| [#15494](https://github.com/vimeo/psalm/pull/15494) | 2026-11-30 | Fix taint flows of @psalm-taint-specialize objects through temporary … | -0.0 % | -0.8 % | phpunit +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46512301601) |
| [`c40495e6db`](https://github.com/vimeo/psalm/commit/c40495e6dbde08a028f846f6a88670ae8fba2142) | 2026-11-30 | Perf: Tokenize type names in runs (#15473) | -0.0 % | +0.1 % | laravel -0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46405614841) |
| [`6f56332ec9`](https://github.com/vimeo/psalm/commit/6f56332ec9761080b9c17aee40badde56e4d5727) | 2026-11-26 | Skip the narrowed-variable check for variables that don't mention it … | -0.0 % | -1.3 % | guzzle-promises +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46351347267) |
| [#12547](https://github.com/vimeo/psalm/pull/12547) | 2026-11-13 | Fix: method with an unknown parameter class is analysed when its file… | -0.0 % | +0.5 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46216517854) |
| [#14039](https://github.com/vimeo/psalm/pull/14039) | 2026-11-17 | Keep a mixed variable mixed after an if that only wrote its offsets | -0.0 % | +0.3 % | drupal +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46394065899) |
| [`e11ccdbe3e`](https://github.com/vimeo/psalm/commit/e11ccdbe3edab93053e15688f8220af91d15853d) | 2026-11-30 | Avoid copying unchanged tokens during type qualification (#15472) | -0.0 % | +0.2 % | doctrine-orm +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46402802835) |
| [#15215](https://github.com/vimeo/psalm/pull/15215) | 2026-11-27 | Keep static intersections bound to their receiver | -0.0 % | -1.4 % | phpunit +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46296378681) |
| [#14708](https://github.com/vimeo/psalm/pull/14708) | 2026-11-23 | Fix Psalter ignoring autoloader and extraFiles when given a single pa… | -0.0 % | +0.1 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46543095142) |

## Plus fortes hausses de temps

| Étape | Date | Sujet | Mémoire | Temps | Pire projet (mémoire) | Mesures |
|---|---|---|---|---|---|---|
| [#13536](https://github.com/vimeo/psalm/pull/13536) | 2026-11-13 | [7.x] Keep taint graph nodes as compact rows: worker results ~600 MB … | -4.2 % | +4.2 % | webmozarts-assert +1.2 % | [1](https://github.com/orklah/psalm/actions/runs/46199173542) [2](https://github.com/orklah/psalm/actions/runs/46199587894) [3](https://github.com/orklah/psalm/actions/runs/46217627295) |
| [#14400](https://github.com/vimeo/psalm/pull/14400) | 2026-11-20 | Report escaped values placed where their escaping doesn't protect them | +0.1 % | +3.2 % | webmozarts-assert +0.4 % | [1](https://github.com/orklah/psalm/actions/runs/46338717844) [2](https://github.com/orklah/psalm/actions/runs/46369189075) [3](https://github.com/orklah/psalm/actions/runs/46370038690) |
| [#14994](https://github.com/vimeo/psalm/pull/14994) | 2026-11-25 | Fix the template a class-string<T>\|T parameter binds from a class str… | +0.0 % | +1.5 % | doctrine-orm +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46280881331) |
| [#14167](https://github.com/vimeo/psalm/pull/14167) | 2026-11-19 | Forget the memoized results of the methods of an object when one of i… | +0.0 % | +1.2 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46315125456) |
| [#14450](https://github.com/vimeo/psalm/pull/14450) | 2026-11-23 | fix(loops): a property read in a loop feeds the property assigned fro… | +0.0 % | +1.1 % | wordpress +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46425081837) |
| [#15124](https://github.com/vimeo/psalm/pull/15124) | 2026-11-26 | Keep side effects when the UnusedVariable fixer removes an assignment | +0.0 % | +1.0 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46540746434) |
| [#14683](https://github.com/vimeo/psalm/pull/14683) | 2026-11-23 | Report the extensions the PHP 8.6 stub image doesn't build yet | +0.4 % | +1.0 % | amphp-amp +1.8 % | [1](https://github.com/orklah/psalm/actions/runs/46394869801) |
| [#14456](https://github.com/vimeo/psalm/pull/14456) | 2026-11-24 | fix(loops): a break that forgot a narrowed property or offset forgets… | +0.0 % | +1.0 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46236174273) |
| [#15422](https://github.com/vimeo/psalm/pull/15422) | 2026-11-30 | fix(loops): keep arithmetic exact on a variable the same pass assigne… | +0.0 % | +0.9 % | monolog +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46526318124) |
| [#13127](https://github.com/vimeo/psalm/pull/13127) | 2026-11-08 | fix(args): report unpacking a union of an array and a non-iterable ty… | +0.0 % | +0.8 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46598053590) |
| [#15181](https://github.com/vimeo/psalm/pull/15181) | 2026-11-27 | Keep the type of a variable defined in a loop that may not run or onl… | +0.0 % | +0.8 % | phpunit +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46614739837) |
| [#14598](https://github.com/vimeo/psalm/pull/14598) | 2026-11-22 | ⭐️ Support star projection `*` in generic type arguments | +0.1 % | +0.8 % | laravel +1.1 % | [1](https://github.com/orklah/psalm/actions/runs/46557948360) |
| [#12827](https://github.com/vimeo/psalm/pull/12827) | 2026-11-08 | fix(properties): a property typed with an imported alias is invariant… | +0.0 % | +0.8 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46260287447) |
| [#15235](https://github.com/vimeo/psalm/pull/15235) | 2026-11-29 | Read more PHPDoc forms (constant masks with *, self:: and static:: in… | +0.0 % | +0.8 % | php-parser +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46213814152) |
| [#15214](https://github.com/vimeo/psalm/pull/15214) | 2026-11-27 | Keep checking a method template's bound against an argument built in … | +0.0 % | +0.7 % | phpunit +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46423392902) |

## Dernières mesures

| Date (UTC) | Type | Base → head | Mémoire | Temps | Verdict | Run |
|---|---|---|---|---|---|---|
| 2026-12-01 09:43:35 | control (repeat a measured step) | [`9564722e61`](https://github.com/vimeo/psalm/commit/9564722e6144c399c3ff9f019f28ebfe7f465ec4) → [`3d3071f0f4`](https://github.com/vimeo/psalm/commit/3d3071f0f4676f75b78ca0d54d256270f6dae74a) | +0.1 % | +0.3 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46618160740) |
| 2026-12-01 09:36:21 | step (random unmeasured step) | [`a0094cef0e`](https://github.com/vimeo/psalm/commit/a0094cef0e683de3fb2c841ef102ee56c099e031) → [`83a0eb5f44`](https://github.com/vimeo/psalm/commit/83a0eb5f4499e8b5c94d82396e222ed35237c0fe) | +0.0 % | -0.0 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46617328554) |
| 2026-12-01 09:31:28 | span (32 steps) | [`4a3bbf4a76`](https://github.com/vimeo/psalm/commit/4a3bbf4a764d2563e738f6c22389e2cef7cd72dd) → [`805b1920d8`](https://github.com/vimeo/psalm/commit/805b1920d8eb7ffeaba7e1b39ddf0d0f187510ff) | +0.1 % | +1.4 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46616293409) |
| 2026-12-01 09:25:23 | step (inside an unexplained span) | [`3e9db5b0f6`](https://github.com/vimeo/psalm/commit/3e9db5b0f6c8eaa556da31c335eff5063b18e8fe) → [`d1c9393b7e`](https://github.com/vimeo/psalm/commit/d1c9393b7ea666f3b82b025317cecfac4dfa6cee) | +0.0 % | -0.1 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46615584242) |
| 2026-12-01 09:21:04 | step (random unmeasured step) | [`aee2445504`](https://github.com/vimeo/psalm/commit/aee2445504771c07ad5efeadae1a14da38422021) → [`4cf69dc9b5`](https://github.com/vimeo/psalm/commit/4cf69dc9b5b9021e24418e38b8a449ddd317f4f7) | +0.0 % | +0.8 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46614739837) |
| 2026-12-01 09:15:55 | step (inside an unexplained span) | [`0c4477e568`](https://github.com/vimeo/psalm/commit/0c4477e5689eafcb136caebde1b87652e69557b1) → [`4028faba5f`](https://github.com/vimeo/psalm/commit/4028faba5f35e57fa94cdda520ce7baefce7e8da) | +0.0 % | -0.1 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46613678053) |
| 2026-12-01 09:09:20 | step (random unmeasured step) | [`76c7f75456`](https://github.com/vimeo/psalm/commit/76c7f754567d0f3c400f1129b35ff98664ad5c21) → [`9ab0b80e52`](https://github.com/vimeo/psalm/commit/9ab0b80e52d6ffb4bf73e136c2c880425532f03d) | -0.0 % | +0.2 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46612725267) |
| 2026-12-01 09:03:25 | span (8 steps) | [`1fd62d25f7`](https://github.com/vimeo/psalm/commit/1fd62d25f7ee43fe823ae51a95c0ec3031faff1a) → [`c36a5d5ff3`](https://github.com/vimeo/psalm/commit/c36a5d5ff34315f579c24771472fa1a2b638e461) | -0.0 % | -1.3 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46611866340) |
| 2026-12-01 08:58:06 | span (16 steps) | [`d792a9bca4`](https://github.com/vimeo/psalm/commit/d792a9bca46bbe0ee22fbc4dd819a453fcdd11dc) → [`52ec8ca364`](https://github.com/vimeo/psalm/commit/52ec8ca36495612d02b93d08fea5731f6205cf67) | +0.1 % | +0.7 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46610825205) |
| 2026-12-01 08:51:30 | step (inside an unexplained span) | [`434758f983`](https://github.com/vimeo/psalm/commit/434758f9832adbf267452c3b95c8a2e3536da0b7) → [`49a29b8999`](https://github.com/vimeo/psalm/commit/49a29b8999f0823383ae59b2441a11670b6de3fb) | +0.0 % | -0.3 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46610030597) |
| 2026-12-01 08:46:24 | step (random unmeasured step) | [`ad7fbf003f`](https://github.com/vimeo/psalm/commit/ad7fbf003f9787d80430f953b0fde48c0e1565b9) → [`957f0f7212`](https://github.com/vimeo/psalm/commit/957f0f72127e500852ec716759f23db3328042b5) | +0.0 % | +0.0 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46609392349) |
| 2026-12-01 08:42:18 | step (random unmeasured step) | [`2e300e5a09`](https://github.com/vimeo/psalm/commit/2e300e5a09fc947728fdd6d868c3c1e5e9dfb099) → [`51f88d3109`](https://github.com/vimeo/psalm/commit/51f88d31096a7c1b4bf0ed2aefc306b8614997e4) | -0.0 % | -0.6 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46608603540) |
| 2026-12-01 08:37:09 | step (inside an unexplained span) | [`12c66b03e9`](https://github.com/vimeo/psalm/commit/12c66b03e91a0db41d3d22b941337f18f329c9ef) → [`62e903994a`](https://github.com/vimeo/psalm/commit/62e903994aae0ad129ec7f10a12ac273894c655a) | +0.0 % | +0.3 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46607583553) |
| 2026-12-01 08:30:31 | step (random unmeasured step) | [`94042ac105`](https://github.com/vimeo/psalm/commit/94042ac10531d8d342e65290422c711d629ad6a1) → [`e204a63b93`](https://github.com/vimeo/psalm/commit/e204a63b93ef13af20bdf5f03cab7d25482da35e) | +0.0 % | -0.6 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46606835558) |
| 2026-12-01 08:25:39 | step (random unmeasured step) | [`4c4e41bbab`](https://github.com/vimeo/psalm/commit/4c4e41bbabe3b9936f36b754e70f4846720e7ef7) → [`c95fe30344`](https://github.com/vimeo/psalm/commit/c95fe303444528c9aa28da8a2b692499b43284d5) | -0.0 % | -0.3 % | warn | [run](https://github.com/orklah/psalm/actions/runs/46605856112) |
| 2026-12-01 08:19:14 | step (inside an unexplained span) | [`d888077598`](https://github.com/vimeo/psalm/commit/d8880775983285e47d78d5268e49d5b6b0a6aab9) → [`4a094155d3`](https://github.com/vimeo/psalm/commit/4a094155d3349995dbead0fa42c0501bad841453) | +0.0 % | -0.3 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46605090141) |
| 2026-12-01 08:14:08 | step (inside an unexplained span) | [`ce9c090ecb`](https://github.com/vimeo/psalm/commit/ce9c090ecb305c5aab9a0e25fd55c613963a68c0) → [`a7b93b2faa`](https://github.com/vimeo/psalm/commit/a7b93b2faa4fd9c41da1e6fb5cef9d2a6c799e4b) | -0.0 % | -0.1 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46604434851) |
| 2026-12-01 08:09:42 | step (inside an unexplained span) | [`346cec919c`](https://github.com/vimeo/psalm/commit/346cec919cf89fecb88d00580752ab8cfbe3782e) → [`41ce4c3228`](https://github.com/vimeo/psalm/commit/41ce4c322864fb63239c6f26b3453ce6078bc491) | +0.0 % | -0.0 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46603842074) |
| 2026-12-01 08:05:33 | control (repeat a measured step) | [`e7c70c9a4c`](https://github.com/vimeo/psalm/commit/e7c70c9a4c3bc0206826816c18d8fb0175087c33) → [`53a3c2087c`](https://github.com/vimeo/psalm/commit/53a3c2087c30eb1caa66f7ce9fdaa2abef3e6bb3) | +0.0 % | +0.1 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46602849307) |
| 2026-12-01 07:58:40 | step (inside an unexplained span) | [`7a89828eff`](https://github.com/vimeo/psalm/commit/7a89828effba3d19c7b6f1509506a21613934d25) → [`42cf7ecdf4`](https://github.com/vimeo/psalm/commit/42cf7ecdf423066daf73e3527091407bbb2c8d2a) | +0.0 % | +0.4 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46601882969) |

<!-- generated:end -->
