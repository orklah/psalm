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

_Mis à jour le 2026-12-01 13:24 UTC — 638 mesures, 474/1446 étapes pertinentes mesurées (1509 étapes depuis `7.0.0`, jusqu’à [`72bd9e531e`](https://github.com/vimeo/psalm/commit/72bd9e531e2c4e8c22b30ac73b7c64cbe9638028))._

Bruit mesuré (A/A, 14 mesures) : écart-type 0.00 % en mémoire, 0.40 % en temps.

## Régressions confirmées

| Étape | Date | Sujet | Mémoire | Temps | Pire projet (mémoire) | Mesures | Raisons |
|---|---|---|---|---|---|---|---|
| [#15484](https://github.com/vimeo/psalm/pull/15484) | 2026-12-01 | Follow the taints of properties fetched and assigned under names that… | +0.3 % | -0.3 % | wordpress +3.0 % | [1](https://github.com/orklah/psalm/actions/runs/46631818944) [2](https://github.com/orklah/psalm/actions/runs/46632671125) | mb:symfony, mb:wordpress |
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
    line [0, 0.01, 0.01, 0.02, 0.05, 0.19, 0.29, 0.33, 0.33, 0.35, 0.36, -3.84, -3.72, -3.73, -3.67, -3.65, -3.44, -3.23, -3.09, -3.09, -2.96, -2.38, -2.34, -1.83, -1.79, -1.66, -1.64, -1.64, -1.53, -0.93]
```

```mermaid
xychart-beta
    title "Temps cumulé depuis 7.0.0 (%)"
    x-axis ["11-02", "11-03", "11-04", "11-05", "11-06", "11-07", "11-08", "11-09", "11-10", "11-11", "11-12", "11-13", "11-14", "11-15", "11-16", "11-17", "11-18", "11-19", "11-20", "11-21", "11-22", "11-23", "11-24", "11-25", "11-26", "11-27", "11-28", "11-29", "11-30", "12-01"]
    y-axis "%"
    line [0.01, 0.24, -0.17, 0.64, -0.44, -0.14, -3.21, -4.09, -3.57, -5.82, -7.29, -6.26, -9, -8.28, -10.38, -10.76, -11.54, -9.6, -7.92, -7.33, -8.01, -7.62, -5.16, -5.01, -6.83, -4.74, -5.14, -6.05, -7.36, -6.93]
```

| Projet | Ref | Mémoire cumulée | Temps cumulé | Étapes |
|---|---|---|---|---|
| amphp-amp | `73c38b323f` | +3.9 % | -39.0 % | 474 |
| doctrine-orm | `4487f85040` | -5.9 % | +9.0 % | 474 |
| drupal | `2d587c5351` | -5.3 % | -14.3 % | 471 |
| guzzle-promises | `094d0ec418` | +3.0 % | -13.8 % | 474 |
| laravel | `1449bf2410` | +2.7 % | -35.1 % | 471 |
| monolog | `d7059e4c69` | -2.8 % | +7.9 % | 474 |
| php-parser | `9e33da9553` | -1.2 % | -6.8 % | 471 |
| phpunit | `4821376960` | -3.1 % | +3.6 % | 474 |
| psl | `f537759b58` | -1.6 % | +12.4 % | 471 |
| symfony | `bf87b9fa8f` | -4.6 % | +10.2 % | 463 |
| tempest | `8fe1705c91` | +0.7 % | -7.7 % | 471 |
| webmozarts-assert | `8a163706bb` | +6.8 % | -45.4 % | 474 |
| wordpress | `97382397b2` | -4.2 % | +80.3 % | 471 |

## Spans

Mesure directe d’un intervalle, comparée à la somme des étapes mesurées dedans. Un écart au-delà de 1 % (mémoire) ou 5 % (temps) fait mesurer en priorité ses étapes non mesurées.

| Base → head | Étapes | Mémoire (span / étapes) | Temps (span / étapes) | Non mesurées | Run |
|---|---|---|---|---|---|
| [`87bdf0bf97`](https://github.com/vimeo/psalm/commit/87bdf0bf97dbd76afa338805eba0365c136bf98d) → [`ac9a3f113c`](https://github.com/vimeo/psalm/commit/ac9a3f113ca27c95188ee77e59c451d6f9bb8f5f) | 32 | +0.5 % / +0.2 % | +1.8 % / -0.7 % | 22 | [run](https://github.com/orklah/psalm/actions/runs/46654362264) |
| [`f781eb8bf8`](https://github.com/vimeo/psalm/commit/f781eb8bf87ea393bb409009183f129e7f516e6b) → [`ac725a372e`](https://github.com/vimeo/psalm/commit/ac725a372e399014663a0a9c0c3c4959f71f62ac) | 8 | -0.0 % / +0.0 % | +0.3 % / +0.3 % | 5 | [run](https://github.com/orklah/psalm/actions/runs/46653495354) |
| [`ca21991e6b`](https://github.com/vimeo/psalm/commit/ca21991e6bdea313605e65fbe2ba38007ef7fb2f) → [`2e300e5a09`](https://github.com/vimeo/psalm/commit/2e300e5a09fc947728fdd6d868c3c1e5e9dfb099) | 32 | +0.0 % / +0.0 % | +1.7 % / +1.8 % | 22 | [run](https://github.com/orklah/psalm/actions/runs/46651399316) |
| [`618ca49c75`](https://github.com/vimeo/psalm/commit/618ca49c75d3fd828e58ee76f166329bb56794e7) → [`72bd9e531e`](https://github.com/vimeo/psalm/commit/72bd9e531e2c4e8c22b30ac73b7c64cbe9638028) | 1509 | -11.4 % / -0.9 % | +15.9 % / -6.9 % | 972 | [run](https://github.com/orklah/psalm/actions/runs/46646473251) |
| [`4a3bbf4a76`](https://github.com/vimeo/psalm/commit/4a3bbf4a764d2563e738f6c22389e2cef7cd72dd) → [`805b1920d8`](https://github.com/vimeo/psalm/commit/805b1920d8eb7ffeaba7e1b39ddf0d0f187510ff) | 32 | +0.1 % / +0.0 % | +1.4 % / -1.3 % | 24 | [run](https://github.com/orklah/psalm/actions/runs/46616293409) |
| [`1fd62d25f7`](https://github.com/vimeo/psalm/commit/1fd62d25f7ee43fe823ae51a95c0ec3031faff1a) → [`c36a5d5ff3`](https://github.com/vimeo/psalm/commit/c36a5d5ff34315f579c24771472fa1a2b638e461) | 8 | -0.0 % / +0.0 % | -1.3 % / -0.8 % | 6 | [run](https://github.com/orklah/psalm/actions/runs/46611866340) |
| [`d792a9bca4`](https://github.com/vimeo/psalm/commit/d792a9bca46bbe0ee22fbc4dd819a453fcdd11dc) → [`52ec8ca364`](https://github.com/vimeo/psalm/commit/52ec8ca36495612d02b93d08fea5731f6205cf67) | 16 | +0.1 % / +0.0 % | +0.7 % / -0.1 % | 13 | [run](https://github.com/orklah/psalm/actions/runs/46610825205) |
| [`96ac8e649c`](https://github.com/vimeo/psalm/commit/96ac8e649cd99da45ed06c860d06b7be5acc2a27) → [`5f2d5c512f`](https://github.com/vimeo/psalm/commit/5f2d5c512fbe47d90148e1ed2efd0c390b9087aa) | 64 | +0.1 % / -0.0 % | +1.1 % / -0.9 % | 41 | [run](https://github.com/orklah/psalm/actions/runs/46587828280) |
| [`3c8355302c`](https://github.com/vimeo/psalm/commit/3c8355302c1f002dbbc7fb1a2d41f8571337f4d7) → [`6248f70bfc`](https://github.com/vimeo/psalm/commit/6248f70bfc06b353ec450cc43e12d94ec4f788e7) | 16 | +0.1 % / +0.0 % | +0.7 % / -1.0 % | 13 | [run](https://github.com/orklah/psalm/actions/runs/46586488189) |
| [`9fbf3e0272`](https://github.com/vimeo/psalm/commit/9fbf3e0272f0f2dec4771149e618c0a86b9b5644) → [`e141f40d40`](https://github.com/vimeo/psalm/commit/e141f40d40d27ace40387afa8b276006ec11d9ff) | 64 | +0.1 % / +0.1 % | +0.5 % / -0.7 % | 45 | [run](https://github.com/orklah/psalm/actions/runs/46584726621) |
| [`cc638e94f3`](https://github.com/vimeo/psalm/commit/cc638e94f3cadabe928a9908334ec09148ccf3e9) → [`805678eec3`](https://github.com/vimeo/psalm/commit/805678eec35e0a1ddf4b3adb4ea7be52324628a6) | 32 | +0.5 % / +0.2 % | +1.9 % / -0.7 % | 22 | [run](https://github.com/orklah/psalm/actions/runs/46578854169) |
| [`5b51a862c1`](https://github.com/vimeo/psalm/commit/5b51a862c10abb47ed2d3555d560efc627f5fb0b) → [`335580662c`](https://github.com/vimeo/psalm/commit/335580662c07e6147a8788b167785e9a07b94636) | 64 | -3.0 % / +0.1 % | -4.7 % / -1.7 % | 44 | [run](https://github.com/orklah/psalm/actions/runs/46577256325) |
| [`2993237fa4`](https://github.com/vimeo/psalm/commit/2993237fa42b7798cf3dfe1c29e044fdbade205c) → [`4f957459f9`](https://github.com/vimeo/psalm/commit/4f957459f96d7c1ba93eddc68938ef103acb029a) | 32 | +0.1 % / +0.0 % | +1.6 % / -0.0 % | 24 | [run](https://github.com/orklah/psalm/actions/runs/46570765372) |
| [`434758f983`](https://github.com/vimeo/psalm/commit/434758f9832adbf267452c3b95c8a2e3536da0b7) → [`8b0c12394e`](https://github.com/vimeo/psalm/commit/8b0c12394e588fc73748234b6802049fa2ba0500) | 8 | +0.0 % / +0.0 % | +0.0 % / -1.3 % | 4 | [run](https://github.com/orklah/psalm/actions/runs/46568132104) |
| [`637a960b6f`](https://github.com/vimeo/psalm/commit/637a960b6f08faa5c3dd1fa23162e00fc4a1093c) → [`cb5f90344e`](https://github.com/vimeo/psalm/commit/cb5f90344ebe258e003a3b9ec9d2ae2a4f838d5b) | 8 | -0.0 % / -0.0 % | -0.0 % / -0.2 % | 6 | [run](https://github.com/orklah/psalm/actions/runs/46558707244) |
| [`c7971d9557`](https://github.com/vimeo/psalm/commit/c7971d9557583a004255053c66acac419d5f5370) → [`8d3ca2036c`](https://github.com/vimeo/psalm/commit/8d3ca2036ca89ee271e1fd288e34a8f9d1c038ae) | 32 | +0.1 % / +0.0 % | +1.1 % / -0.6 % | 23 | [run](https://github.com/orklah/psalm/actions/runs/46555147006) |
| [`81acf71bc7`](https://github.com/vimeo/psalm/commit/81acf71bc7acf653585a288137b69505548cc9c9) → [`472dc11acf`](https://github.com/vimeo/psalm/commit/472dc11acf181497607d1b7ea55cabf0d6d7dc5d) | 16 | -3.1 % / +0.0 % | -1.8 % / -0.5 % | 11 | [run](https://github.com/orklah/psalm/actions/runs/46553723819) |
| [`8033ab13b4`](https://github.com/vimeo/psalm/commit/8033ab13b4e496324b5b107a1a9dbf9acc950879) → [`7ca2302935`](https://github.com/vimeo/psalm/commit/7ca230293577ed0dc76c239688b3e912608464a9) | 16 | +0.0 % / +0.0 % | -0.7 % / -0.9 % | 9 | [run](https://github.com/orklah/psalm/actions/runs/46538481515) |
| [`6b38ec2c65`](https://github.com/vimeo/psalm/commit/6b38ec2c653d4cb6b19e36e69a21b1256080cf7c) → [`27a59df3eb`](https://github.com/vimeo/psalm/commit/27a59df3ebf21fff9425c4d4c5ed168e93cb90d6) | 64 | +0.1 % / +0.0 % | +0.8 % / -1.1 % | 51 | [run](https://github.com/orklah/psalm/actions/runs/46536810282) |
| [`d4779facdd`](https://github.com/vimeo/psalm/commit/d4779facddcfec9d35746a465bf38a8792f09f04) → [`58aa90687e`](https://github.com/vimeo/psalm/commit/58aa90687e0b53120f5ff88aedd5afa9d640f6bb) | 8 | +0.0 % / -0.0 % | -0.3 % / +0.0 % | 5 | [run](https://github.com/orklah/psalm/actions/runs/46521061042) |

## Plus fortes hausses de mémoire

| Étape | Date | Sujet | Mémoire | Temps | Pire projet (mémoire) | Mesures |
|---|---|---|---|---|---|---|
| [#13539](https://github.com/vimeo/psalm/pull/13539) | 2026-11-25 | [7.x] Report taint flows after the resolution's fixed point: resoluti… | +0.5 % | -0.1 % | drupal +2.9 % | [1](https://github.com/orklah/psalm/actions/runs/46203573357) [2](https://github.com/orklah/psalm/actions/runs/46203973505) |
| [#14683](https://github.com/vimeo/psalm/pull/14683) | 2026-11-23 | Report the extensions the PHP 8.6 stub image doesn't build yet | +0.4 % | +1.0 % | amphp-amp +1.8 % | [1](https://github.com/orklah/psalm/actions/runs/46394869801) |
| [#15484](https://github.com/vimeo/psalm/pull/15484) | 2026-12-01 | Follow the taints of properties fetched and assigned under names that… | +0.3 % | -0.3 % | wordpress +3.0 % | [1](https://github.com/orklah/psalm/actions/runs/46631818944) [2](https://github.com/orklah/psalm/actions/runs/46632671125) |
| [#15488](https://github.com/vimeo/psalm/pull/15488) | 2026-12-01 | Treat what filter_input(), getallheaders() and other request function… | +0.1 % | +0.3 % | drupal +1.3 % | [1](https://github.com/orklah/psalm/actions/runs/46620525296) |
| [#14177](https://github.com/vimeo/psalm/pull/14177) | 2026-11-19 | Read a dynamic property as what the object holds under its name | +0.1 % | +0.4 % | laravel +1.1 % | [1](https://github.com/orklah/psalm/actions/runs/46349024820) |
| [#12921](https://github.com/vimeo/psalm/pull/12921) | 2026-11-07 | feat(stubs): substr of a non-empty-string from its start is non-empty | +0.1 % | +0.1 % | wordpress +1.5 % | [1](https://github.com/orklah/psalm/actions/runs/46563611884) |
| [#14598](https://github.com/vimeo/psalm/pull/14598) | 2026-11-22 | ⭐️ Support star projection `*` in generic type arguments | +0.1 % | +0.8 % | laravel +1.1 % | [1](https://github.com/orklah/psalm/actions/runs/46557948360) |
| [#15205](https://github.com/vimeo/psalm/pull/15205) | 2026-12-01 | Report a value after a literal URL start again once text is put befor… | +0.1 % | +0.4 % | laravel +0.3 % | [1](https://github.com/orklah/psalm/actions/runs/46630865371) |
| [#13112](https://github.com/vimeo/psalm/pull/13112) | 2026-11-18 | fix(taint): link the arguments after the first one a variadic collect… | +0.1 % | -0.1 % | drupal +0.4 % | [1](https://github.com/orklah/psalm/actions/runs/46367331492) |
| [#15035](https://github.com/vimeo/psalm/pull/15035) | 2026-11-30 | fix(taint): an unpacked array of unknown shape keeps its taint in the… | +0.1 % | -0.5 % | symfony +1.1 % | [1](https://github.com/orklah/psalm/actions/runs/46513268023) |
| [#14400](https://github.com/vimeo/psalm/pull/14400) | 2026-11-20 | Report escaped values placed where their escaping doesn't protect them | +0.1 % | +3.2 % | webmozarts-assert +0.4 % | [1](https://github.com/orklah/psalm/actions/runs/46338717844) [2](https://github.com/orklah/psalm/actions/runs/46369189075) [3](https://github.com/orklah/psalm/actions/runs/46370038690) |
| [#14696](https://github.com/vimeo/psalm/pull/14696) | 2026-11-23 | Follow taint through the builtin parameters PHP 8.0 renamed, when ana… | +0.1 % | +0.7 % | wordpress +0.9 % | [1](https://github.com/orklah/psalm/actions/runs/46597154759) |
| [#14234](https://github.com/vimeo/psalm/pull/14234) | 2026-11-23 | Report the functions and classes of extensions composer.json doesn't … | +0.1 % | +0.2 % | amphp-amp +0.8 % | [1](https://github.com/orklah/psalm/actions/runs/46290536781) |
| [#14194](https://github.com/vimeo/psalm/pull/14194) | 2026-11-19 | Keep the arrays holding an item bound by reference in sync | +0.1 % | +0.3 % | wordpress +1.1 % | [1](https://github.com/orklah/psalm/actions/runs/46301888909) [2](https://github.com/orklah/psalm/actions/runs/46599350291) |
| [#13746](https://github.com/vimeo/psalm/pull/13746) | 2026-11-14 | Inherit the parent's @var type for a redeclared property without one | +0.1 % | -1.4 % | webmozarts-assert +0.2 % | [1](https://github.com/orklah/psalm/actions/runs/46252028674) |

## Plus fortes baisses de mémoire

| Étape | Date | Sujet | Mémoire | Temps | Pire projet (mémoire) | Mesures |
|---|---|---|---|---|---|---|
| [#13536](https://github.com/vimeo/psalm/pull/13536) | 2026-11-13 | [7.x] Keep taint graph nodes as compact rows: worker results ~600 MB … | -4.2 % | +4.2 % | webmozarts-assert +1.2 % | [1](https://github.com/orklah/psalm/actions/runs/46199173542) [2](https://github.com/orklah/psalm/actions/runs/46199587894) [3](https://github.com/orklah/psalm/actions/runs/46217627295) |
| [#14979](https://github.com/vimeo/psalm/pull/14979) | 2026-11-25 | fix(taint): an unpacked element no longer taints the parameter of ano… | -0.1 % | +0.2 % | psl +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46279923400) |
| [#13651](https://github.com/vimeo/psalm/pull/13651) | 2026-11-19 | Report a sink of a variadic parameter once for an argument after its … | -0.1 % | -0.0 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46329465177) |
| [#15485](https://github.com/vimeo/psalm/pull/15485) | 2026-12-01 | Report a value after a literal URL start again once a builtin cuts th… | -0.0 % | -0.2 % | wordpress +0.2 % | [1](https://github.com/orklah/psalm/actions/runs/46623358774) |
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
| [#15515](https://github.com/vimeo/psalm/pull/15515) | 2026-12-01 | Expand the types of a class constant and its override before comparin… | -0.0 % | -0.5 % | tempest +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46636864082) |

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
| [#14703](https://github.com/vimeo/psalm/pull/14703) | 2026-11-23 | Share the steps instance and static method calls have in common (expe… | +0.0 % | +1.0 % | webmozarts-assert +0.1 % | [1](https://github.com/orklah/psalm/actions/runs/46649760969) |
| [#15422](https://github.com/vimeo/psalm/pull/15422) | 2026-11-30 | fix(loops): keep arithmetic exact on a variable the same pass assigne… | +0.0 % | +0.9 % | monolog +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46526318124) |
| [#13127](https://github.com/vimeo/psalm/pull/13127) | 2026-11-08 | fix(args): report unpacking a union of an array and a non-iterable ty… | +0.0 % | +0.8 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46598053590) |
| [#15181](https://github.com/vimeo/psalm/pull/15181) | 2026-11-27 | Keep the type of a variable defined in a loop that may not run or onl… | +0.0 % | +0.8 % | phpunit +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46614739837) |
| [#14598](https://github.com/vimeo/psalm/pull/14598) | 2026-11-22 | ⭐️ Support star projection `*` in generic type arguments | +0.1 % | +0.8 % | laravel +1.1 % | [1](https://github.com/orklah/psalm/actions/runs/46557948360) |
| [#12827](https://github.com/vimeo/psalm/pull/12827) | 2026-11-08 | fix(properties): a property typed with an imported alias is invariant… | +0.0 % | +0.8 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46260287447) |
| [#15235](https://github.com/vimeo/psalm/pull/15235) | 2026-11-29 | Read more PHPDoc forms (constant masks with *, self:: and static:: in… | +0.0 % | +0.8 % | php-parser +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46213814152) |

## Dernières mesures

| Date (UTC) | Type | Base → head | Mémoire | Temps | Verdict | Run |
|---|---|---|---|---|---|---|
| 2026-12-01 13:24:39 | step (inside an unexplained span) | [`4b9b8d0387`](https://github.com/vimeo/psalm/commit/4b9b8d0387d6fb279cb2c5cbdfe48cefcf55aaff) → [`e3586fb954`](https://github.com/vimeo/psalm/commit/e3586fb9542ad66e37122f7c7ddf6b9a9ea7eaec) | -0.0 % | -0.3 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46655184633) |
| 2026-12-01 13:19:47 | span (32 steps) | [`87bdf0bf97`](https://github.com/vimeo/psalm/commit/87bdf0bf97dbd76afa338805eba0365c136bf98d) → [`ac9a3f113c`](https://github.com/vimeo/psalm/commit/ac9a3f113ca27c95188ee77e59c451d6f9bb8f5f) | +0.5 % | +1.8 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46654362264) |
| 2026-12-01 13:15:05 | span (8 steps) | [`f781eb8bf8`](https://github.com/vimeo/psalm/commit/f781eb8bf87ea393bb409009183f129e7f516e6b) → [`ac725a372e`](https://github.com/vimeo/psalm/commit/ac725a372e399014663a0a9c0c3c4959f71f62ac) | -0.0 % | +0.3 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46653495354) |
| 2026-12-01 13:10:01 | step (inside an unexplained span) | [`ea3311c81f`](https://github.com/vimeo/psalm/commit/ea3311c81f06ed392a961bed1f993c1b76f4c2fb) → [`ddd807d4ed`](https://github.com/vimeo/psalm/commit/ddd807d4edbf74fd594404acb4ed4b9f237a4365) | +0.0 % | -0.3 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46652460259) |
| 2026-12-01 13:03:54 | span (32 steps) | [`ca21991e6b`](https://github.com/vimeo/psalm/commit/ca21991e6bdea313605e65fbe2ba38007ef7fb2f) → [`2e300e5a09`](https://github.com/vimeo/psalm/commit/2e300e5a09fc947728fdd6d868c3c1e5e9dfb099) | +0.0 % | +1.7 % | warn | [run](https://github.com/orklah/psalm/actions/runs/46651399316) |
| 2026-12-01 12:57:44 | step (inside an unexplained span) | [`30a786dbbf`](https://github.com/vimeo/psalm/commit/30a786dbbf9b97d5f12409b656ff6e94de5717e3) → [`a2afff4a9b`](https://github.com/vimeo/psalm/commit/a2afff4a9b8153c0a9d80444e1903d98fbfebe21) | +0.0 % | +0.2 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46650658135) |
| 2026-12-01 12:53:20 | step (inside an unexplained span) | [`5284b309bb`](https://github.com/vimeo/psalm/commit/5284b309bb35448ca24cd04b50bbaeb78e4a870f) → [`2ff95ddec4`](https://github.com/vimeo/psalm/commit/2ff95ddec4eedba6c97c5adce2b3f964d9119e1a) | +0.0 % | +1.0 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46649760969) |
| 2026-12-01 12:48:03 | step (random unmeasured step) | [`4d58897f25`](https://github.com/vimeo/psalm/commit/4d58897f25c2a2c93f04c09f8f9db17dfd917699) → [`a35b6241b4`](https://github.com/vimeo/psalm/commit/a35b6241b43ed8430a329fe96ca7521c4a5aec3a) | -0.0 % | +0.2 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46648947112) |
| 2026-12-01 12:43:12 | step (inside an unexplained span) | [`7cbb05610a`](https://github.com/vimeo/psalm/commit/7cbb05610af7e5b4a3864f6aeb344bf1120baf47) → [`5ae5547150`](https://github.com/vimeo/psalm/commit/5ae5547150b3b097f8027e64770abaf1a5ef761c) | +0.0 % | -0.6 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46648001987) |
| 2026-12-01 12:37:34 | span (since 7.0.0) | [`618ca49c75`](https://github.com/vimeo/psalm/commit/618ca49c75d3fd828e58ee76f166329bb56794e7) → [`72bd9e531e`](https://github.com/vimeo/psalm/commit/72bd9e531e2c4e8c22b30ac73b7c64cbe9638028) | -11.4 % | +15.9 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46646473251) |
| 2026-12-01 12:28:21 | step (random unmeasured step) | [`785957cf88`](https://github.com/vimeo/psalm/commit/785957cf88fed6e5626a7b7e0f12f29dac31a671) → [`40efa1ea18`](https://github.com/vimeo/psalm/commit/40efa1ea1831e011e5c08e7e627864c9b4d9bb72) | +0.0 % | +0.3 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46645245642) |
| 2026-12-01 12:20:59 | step (random unmeasured step) | [`6647292ba2`](https://github.com/vimeo/psalm/commit/6647292ba201e32b47dc74712bd40932f4f1c00d) → [`4303c7dbbc`](https://github.com/vimeo/psalm/commit/4303c7dbbc23efaac3d988707b4acf4d5508a9cc) | +0.0 % | +0.3 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46644277915) |
| 2026-12-01 12:15:07 | aa (same commit on both sides (noise)) | [`a84681d497`](https://github.com/vimeo/psalm/commit/a84681d497162ad8ae26120d3d3f2f51e218525e) → [`a84681d497`](https://github.com/vimeo/psalm/commit/a84681d497162ad8ae26120d3d3f2f51e218525e) | +0.0 % | -0.4 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46643462245) |
| 2026-12-01 12:10:07 | step (inside an unexplained span) | [`7b22b42e96`](https://github.com/vimeo/psalm/commit/7b22b42e9646b6c455f4bfa0d8fa26a90b7b0e99) → [`346cec919c`](https://github.com/vimeo/psalm/commit/346cec919cf89fecb88d00580752ab8cfbe3782e) | +0.0 % | +0.0 % | warn | [run](https://github.com/orklah/psalm/actions/runs/46642788342) |
| 2026-12-01 12:05:53 | step (inside an unexplained span) | [`520b58592f`](https://github.com/vimeo/psalm/commit/520b58592f4475b28550f61b23a25467dc531075) → [`80dc7af934`](https://github.com/vimeo/psalm/commit/80dc7af934030827fed457f851d894df9f3aaba7) | -0.0 % | -0.1 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46641870057) |
| 2026-12-01 12:00:16 | step (inside an unexplained span) | [`4783f1cfb2`](https://github.com/vimeo/psalm/commit/4783f1cfb24d00809dcc9cb9273f95b7bea3e005) → [`6428135e56`](https://github.com/vimeo/psalm/commit/6428135e5626874a058e6d44820f28dcbb84691b) | -0.0 % | -0.5 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46641112878) |
| 2026-12-01 11:55:30 | step (random unmeasured step) | [`0e5ddd7507`](https://github.com/vimeo/psalm/commit/0e5ddd7507135b094d2998150c01f5b03660c56d) → [`a10be89834`](https://github.com/vimeo/psalm/commit/a10be8983434c2c415d67260bb0b3b309db02a3a) | +0.0 % | -0.0 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46640284870) |
| 2026-12-01 11:50:16 | step (inside an unexplained span) | [`df8e999931`](https://github.com/vimeo/psalm/commit/df8e999931785c38e5203a38469337451ee1eff3) → [`668f2a37b9`](https://github.com/vimeo/psalm/commit/668f2a37b9057db2f850a8ff108043950f7c212d) | +0.0 % | -0.1 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46639375573) |
| 2026-12-01 11:44:35 | step (random unmeasured step) | [`5f3ff7b38c`](https://github.com/vimeo/psalm/commit/5f3ff7b38cb7fde0866bb1a1e3a406767ac964cf) → [`127f608db9`](https://github.com/vimeo/psalm/commit/127f608db981d5e1d023603514f7bbfcaae8f570) | +0.0 % | +0.0 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46638662998) |
| 2026-12-01 11:40:09 | step (inside an unexplained span) | [`0e5a4e818a`](https://github.com/vimeo/psalm/commit/0e5a4e818a5558c127b51f5c944732b00d1e65ba) → [`2863c1f6f7`](https://github.com/vimeo/psalm/commit/2863c1f6f741b1dc1cd486e29b63d3028d55b73a) | +0.0 % | +0.1 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46637945372) |

<!-- generated:end -->
