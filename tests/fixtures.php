<?php
// Réponses figées des catalogues (TVmaze, TMDB, Google Books, RAWG) pour les tests hors ligne (BATONS_HTTP_FIXTURES).
return [
 '#api\.tvmaze\.com/search/shows\?q=bear#' => json_encode([
   ['score'=>0.9,'show'=>['id'=>61203,'name'=>'The Bear','premiered'=>'2022-06-23','image'=>['medium'=>'https://static.tvmaze.com/uploads/images/medium_portrait/1/1.jpg']]],
   ['score'=>0.5,'show'=>['id'=>111,'name'=>'Bear Grylls','premiered'=>'2010-01-01','image'=>null]],
 ]),
 '#api\.tvmaze\.com/shows/61203/episodes#' => json_encode(array_merge(
   array_map(fn($i)=>['season'=>1,'number'=>$i,'name'=>"E$i",'airdate'=>'2022-06-23','airstamp'=>'2022-06-23T04:00:00+00:00','runtime'=>30], range(1,8)),
   array_map(fn($i)=>['season'=>2,'number'=>$i,'name'=>"E$i",'airdate'=>'2023-06-22','airstamp'=>'2023-06-22T04:00:00+00:00','runtime'=>35], range(1,10)),
   // Saison annoncée, pas encore diffusée : jamais proposée comme épisode suivant (v0.41).
   array_map(fn($i)=>['season'=>3,'number'=>$i,'name'=>"E$i",'airdate'=>'2099-06-01','airstamp'=>'2099-06-01T04:00:00+00:00'], range(1,2)))),
 '#api\.tvmaze\.com/shows/61203$#' => json_encode(['id'=>61203,'name'=>'The Bear','premiered'=>'2022-06-23','image'=>null,'status'=>'Running','averageRuntime'=>33]),
 '#api\.themoviedb\.org/3/search/movie#' => json_encode(['results'=>[
   ['id'=>27205,'title'=>'Inception','original_title'=>'Inception','release_date'=>'2010-07-15','poster_path'=>'/x.jpg'],
   ['id'=>1,'title'=>'Le Fabuleux Destin','original_title'=>'Amélie','release_date'=>'2001-04-25','poster_path'=>null]]]),
 '#api\.themoviedb\.org/3/movie/27205#' => json_encode(['id'=>27205,'title'=>'Inception','original_title'=>'Inception','release_date'=>'2010-07-15','poster_path'=>'/x.jpg']),
 '#www\.googleapis\.com/books/v1/volumes\?#' => json_encode(['items'=>[
   ['id'=>'abc123XYZ','volumeInfo'=>['title'=>'Astérix le Gaulois','authors'=>['Goscinny','Uderzo'],'publishedDate'=>'1961']]]]),
 '#www\.googleapis\.com/books/v1/volumes/abc123XYZ#' => json_encode(['id'=>'abc123XYZ','volumeInfo'=>['title'=>'Astérix le Gaulois','authors'=>['Goscinny','Uderzo'],'publishedDate'=>'1961']]),
  '#api\.rawg\.io/api/games\?#' => json_encode(['results'=>[['id'=>3328,'name'=>'The Witcher 3: Wild Hunt','released'=>'2015-05-18','background_image'=>'https://media.rawg.io/media/games/x.jpg','platforms'=>[['platform'=>['name'=>'PC']],['platform'=>['name'=>'PlayStation 4']]]]]]),
  '#api\.rawg\.io/api/games/3328#' => json_encode(['id'=>3328,'name'=>'The Witcher 3: Wild Hunt','released'=>'2015-05-18','background_image'=>null]),
  // Gaming History (arcade, v0.42.1) : extrait d'une vraie réponse « search=galaga ».
  '#arcade-history\.com/api\.php\?search=galaga#i' => json_encode(['status' => 'success', 'plan' => 'FREE', 'page' => 1, 'data' => [
    ['id' => 898, 'game' => 'Galaga [Upright model]', 'rom' => 'galaga,galagao,', 'publisher' => 'NAMCO, Ltd. [Japan]', 'year' => '1981', 'category' => 'ARCADE', 'type' => 'Arcade Video Game', 'images' => null],
    ['id' => 899, 'game' => "Galaga '88", 'rom' => 'galaga88j,', 'publisher' => 'NAMCO, Ltd. [Japan]', 'year' => '1987', 'category' => 'ARCADE', 'type' => 'Arcade Video Game', 'images' => null],
    ['id' => 31736, 'game' => 'Galaga [Model 508]', 'rom' => 'galagamw,galagamk,galagamf,', 'publisher' => 'Midway Mfg. Co. [Schiller Park, IL, USA]', 'year' => '1981', 'category' => 'ARCADE', 'type' => 'Arcade Video Game', 'images' => null],
    ['id' => 50139, 'game' => 'Galaga [Model CX7805]', 'rom' => 'galaga,galagau,', 'publisher' => 'Atari Corp. [CA, USA]', 'year' => '1987', 'category' => 'CONSOLES', 'type' => 'Atari 7800 cart.', 'images' => null],
    ['id' => 29804, 'game' => 'Super Galaga 2', 'rom' => '', 'publisher' => 'Promat Co., Ltd [Korea]', 'year' => '199?', 'category' => 'ARCADE', 'type' => 'Arcade Video Game', 'images' => null],
  ]]),
  '#arcade-history\.com/api\.php\?id=898#' => json_encode(['status' => 'success', 'data' => [
    ['id' => 898, 'game' => 'Galaga [Upright model]', 'rom' => 'galaga,galagao,', 'publisher' => 'NAMCO, Ltd. [Japan]', 'year' => '1981', 'category' => 'ARCADE', 'type' => 'Arcade Video Game', 'images' => null],
  ]]),
];
