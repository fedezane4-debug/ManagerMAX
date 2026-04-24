<?php
session_start();

/* ================= INIT ================= */
$_SESSION['g'] = $_SESSION['g'] ?? [
    'teams'=>[],
    'players'=>[],
    'schedule'=>[],
    'round'=>0,
    'results'=>[],
    'cup'=>[],
    'cup_results'=>[],
    'cup_round'=>0,
    'cup_winner'=>null
];

$g = &$_SESSION['g'];

/* ================= RESET ================= */
if(isset($_POST['reset'])){
    session_destroy();
    header("Location:index.php");
    exit;
}

/* ================= DEFAULT TEAM ================= */
function defaultTeam($i){
    $names=["Lions","Tigers","Eagles","Sharks","Wolves","Dragons","Panthers","Falcons","Bulls","Ravens","Knights","Warriors","Kings","Giants","Spartans","Storm","Pirates","Rockets","Phoenix","Titans"];
    return $names[$i];
}

/* ================= CREATE ================= */
if(isset($_POST['create'])){
    $g = [
        'teams'=>[],
        'players'=>[],
        'schedule'=>[],
        'round'=>0,
        'results'=>[],
        'cup'=>[],
        'cup_results'=>[],
        'cup_round'=>0,
        'cup_winner'=>null
    ];

    for($i=0;$i<20;$i++){
        $name = trim($_POST['team'][$i] ?? "");
        if($name=="") $name=defaultTeam($i);
        $g['teams'][$name]=[
            'pt'=>0,'gf'=>0,'gs'=>0,
            'w'=>0,'d'=>0,'l'=>0,
            'form'=>[]
        ];
    }

    foreach(array_keys($g['teams']) as $t){
        for($i=0;$i<11;$i++){
            $g['players'][]=['team'=>$t,'skill'=>rand(60,90)];
        }
    }

    $g['schedule']=schedule(array_keys($g['teams']));
}

/* ================= SCHEDULE ANDATA/RITORNO ================= */
function schedule($teams){
    $n=count($teams);
    if($n%2!=0){$teams[]="BYE";$n++;}
    $rounds=[];
    for($r=0;$r<$n-1;$r++){
        $matches=[];
        for($i=0;$i<$n/2;$i++){
            $home=$teams[$i];
            $away=$teams[$n-$i-1];
            if($home!="BYE" && $away!="BYE"){
                $matches[]=[$home,$away];
            }
        }
        $rounds[]=$matches;
        $last=array_pop($teams);
        array_splice($teams,1,0,[$last]);
    }
    $return=[];
    foreach($rounds as $r){
        $tmp=[];
        foreach($r as $m){
            $tmp[]=[$m[1],$m[0]];
        }
        $return[]=$tmp;
    }
    return array_merge($rounds,$return);
}

/* ================= STRENGTH ================= */
function strength($team){
    global $g;
    $p=array_filter($g['players'],fn($x)=>$x['team']==$team);
    return $p ? array_sum(array_column($p,'skill'))/count($p) : 50;
}

/* ================= MATCH ================= */
function play(&$g,$a,$b){
    $sa=strength($a);
    $sb=strength($b);
    $diff=$sa-$sb;
    $g1=max(0,min(4,rand(0,2)+round($diff/25)));
    $g2=max(0,min(4,rand(0,2)-round($diff/25)));

    $g['teams'][$a]['gf']+=$g1;
    $g['teams'][$a]['gs']+=$g2;
    $g['teams'][$b]['gf']+=$g2;
    $g['teams'][$b]['gs']+=$g1;

    if($g1>$g2){
        $g['teams'][$a]['pt']+=3;
        $g['teams'][$a]['w']++;
        $g['teams'][$b]['l']++;
        $g['teams'][$a]['form'][]="W";
        $g['teams'][$b]['form'][]="L";
    }elseif($g2>$g1){
        $g['teams'][$b]['pt']+=3;
        $g['teams'][$b]['w']++;
        $g['teams'][$a]['l']++;
        $g['teams'][$b]['form'][]="W";
        $g['teams'][$a]['form'][]="L";
    }else{
        $g['teams'][$a]['pt']++;
        $g['teams'][$b]['pt']++;
        $g['teams'][$a]['d']++;
        $g['teams'][$b]['d']++;
        $g['teams'][$a]['form'][]="D";
        $g['teams'][$b]['form'][]="D";
    }

    return "$a $g1 - $g2 $b";
}

/* ================= PLAY ROUND ================= */
if(isset($_POST['play_round'])){
    if(isset($g['schedule'][$g['round']])){
        foreach($g['schedule'][$g['round']] as $i=>$m){
            $g['results'][$g['round']][$i]=play($g,$m[0],$m[1]);
        }
        $g['round']++;
    }
}

/* ================= SIMULATE ALL ================= */
if(isset($_POST['simulate_all'])){
    while(isset($g['schedule'][$g['round']])){
        foreach($g['schedule'][$g['round']] as $i=>$m){
            $g['results'][$g['round']][$i]=play($g,$m[0],$m[1]);
        }
        $g['round']++;
    }
}

/* ================= COPPA ================= */
if(isset($_POST['cup_start'])){
    $teams=array_keys($g['teams']);
    // Ensure power of 2 for bracket
    $n = count($teams);
    $pow2 = 1;
    while($pow2 < $n) $pow2 *= 2;
    // Pad with BYE if needed
    while(count($teams) < $pow2) $teams[] = "BYE";
    shuffle($teams);
    $g['cup']=array_chunk($teams,2);
    $g['cup_round']=1;
    $g['cup_results']=[];
    $g['cup_winner']=null;
    // Store initial bracket for visualization
    $g['bracket_initial'] = $teams;
    $g['bracket_winners'] = [];
}

if(isset($_POST['cup_play']) && is_array($g['cup'])){
    $next=[];
    $roundRes=[];

    foreach($g['cup'] as $m){
        // FIX WARNING line 363: check array has exactly 2 real teams
        if(!isset($m[0]) || !isset($m[1])){
            if(isset($m[0])) $next[] = $m[0];
            continue;
        }
        // Skip BYE matchups - auto-advance real team
        if($m[0] === "BYE"){ $next[] = $m[1]; $roundRes[] = $m[1]." (bye)"; continue; }
        if($m[1] === "BYE"){ $next[] = $m[0]; $roundRes[] = $m[0]." (bye)"; continue; }

        $res=play($g,$m[0],$m[1]);
        $parts=explode(" ",$res);
        $g1=(int)$parts[1];
        $g2=(int)$parts[3];

        if($g1==$g2){
            if(rand(0,1)){ $g1++; $winner=$m[0]; }
            else{ $g2++; $winner=$m[1]; }
            $res="$m[0] $g1 - $g2 $m[1] (dts)";
        }else{
            $winner=($g1>$g2)?$m[0]:$m[1];
        }

        $roundRes[]=$res;
        $next[]=$winner;
    }

    $g['cup_results'][$g['cup_round']]=$roundRes;
    $g['bracket_winners'][$g['cup_round']] = $next;

    if(count($next)==1){
        $g['cup_winner']=$next[0];
        $g['cup']=null;
    }else{
        $g['cup']=array_chunk($next,2);
        $g['cup_round']++;
    }
}

/* ================= BUILD BRACKET DATA ================= */
function buildBracketRounds(){
    global $g;
    if(empty($g['bracket_initial'])) return [];

    $rounds = [];
    $current = $g['bracket_initial'];

    // Round 1: initial teams
    $r1 = [];
    foreach(array_chunk($current, 2) as $pair){
        $r1[] = [
            'home' => $pair[0] ?? 'BYE',
            'away' => $pair[1] ?? 'BYE',
        ];
    }
    $rounds[] = ['matches' => $r1, 'label' => getRoundLabel(count($r1))];

    // Subsequent rounds from winners
    $i = 1;
    while(isset($g['bracket_winners'][$i])){
        $winners = $g['bracket_winners'][$i];
        $matches = [];
        foreach(array_chunk($winners, 2) as $pair){
            $matches[] = [
                'home' => $pair[0] ?? '?',
                'away' => $pair[1] ?? '?',
            ];
        }
        if(!empty($matches)){
            $rounds[] = ['matches' => $matches, 'label' => getRoundLabel(count($matches))];
        }
        $i++;
    }

    // Add future rounds as TBD
    $lastWinners = isset($g['bracket_winners'][max(array_keys($g['bracket_winners']) ?: [0])])
        ? $g['bracket_winners'][max(array_keys($g['bracket_winners']) ?: [0])]
        : $g['bracket_initial'];

    if($g['cup_winner'] === null && is_array($g['cup'])){
        // Already shown current bracket in winners
    }

    return $rounds;
}

function getRoundLabel($matchCount){
    if($matchCount >= 8) return "Ottavi";
    if($matchCount == 4) return "Quarti";
    if($matchCount == 2) return "Semifinale";
    if($matchCount == 1) return "Finale";
    return "Turno";
}

/* ================= GET ROUND RESULT STRING ================= */
function getRoundResult($roundIdx, $matchIdx){
    global $g;
    $r = $roundIdx + 1;
    if(isset($g['cup_results'][$r][$matchIdx])){
        return $g['cup_results'][$r][$matchIdx];
    }
    return null;
}

$tab=$_GET['tab'] ?? "home";
$view_round = isset($_GET['view_round']) ? (int)$_GET['view_round'] : ($g['round'] > 0 ? $g['round'] - 1 : 0);

// Clamp to valid range
$totalRoundsPlayed = count($g['results']);
if($view_round >= $totalRoundsPlayed && $totalRoundsPlayed > 0) $view_round = $totalRoundsPlayed - 1;
if($view_round < 0) $view_round = 0;
?>
<!DOCTYPE html>
<html lang="it">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Manager MAX</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Rajdhani:wght@400;600;700&family=Exo+2:wght@300;400;700;900&display=swap" rel="stylesheet">
<link rel="stylesheet" href="style.css">
</head>
<body>

<nav class="nav">
    <div class="nav-brand">
        <span class="nav-icon">⚽</span>
        <span class="nav-title">Manager<strong>MAX</strong></span>
    </div>
    <div class="nav-badge">
        <span class="badge-label">GIORNATA</span>
        <span class="badge-value"><?= $g['round'] ?>/<?= count($g['schedule']) ?></span>
    </div>
</nav>

<div class="menu">
    <a href="?" class="<?= $tab=='home' ? 'active' : '' ?>"><span>🏠</span> Home</a>
    <a href="?tab=league" class="<?= $tab=='league' ? 'active' : '' ?>"><span>🏆</span> Campionato</a>
    <a href="?tab=cup" class="<?= $tab=='cup' ? 'active' : '' ?>"><span>🥇</span> Coppa</a>
</div>

<div class="container">

<?php if($tab=="home"): ?>
<div class="home-header">
    <h1>Crea il tuo Campionato</h1>
    <p>Inserisci i nomi delle 20 squadre o usa quelli predefiniti</p>
</div>
<div class="card">
    <form method="post">
        <div class="teams-grid">
        <?php for($i=0;$i<20;$i++): ?>
            <div class="team-input-wrap">
                <span class="team-num"><?= $i+1 ?></span>
                <input name="team[<?= $i ?>]" placeholder="<?= defaultTeam($i) ?>" autocomplete="off">
            </div>
        <?php endfor; ?>
        </div>
        <div class="btn-row">
            <button name="create" class="btn-primary">⚡ Crea Campionato</button>
            <button name="reset" class="btn-danger">🗑️ Reset</button>
        </div>
    </form>
</div>
<?php endif; ?>

<?php if($tab=="league"): ?>

<div class="league-controls card">
    <form method="post" class="controls-form">
        <?php $roundsLeft = count($g['schedule']) - $g['round']; ?>
        <button name="play_round" class="btn-primary" <?= $roundsLeft<=0 ? 'disabled' : '' ?>>
            📅 Gioca Giornata <?= $g['round']+1 ?>
        </button>
        <button name="simulate_all" class="btn-secondary" <?= $roundsLeft<=0 ? 'disabled' : '' ?>>
            ⚡ Simula Tutto
        </button>
        <?php if($roundsLeft <= 0 && !empty($g['results'])): ?>
            <span class="season-end">✅ Stagione completata!</span>
        <?php endif; ?>
    </form>
</div>

<?php if(!empty($g['results'])): ?>
<!-- ROUND SELECTOR -->
<div class="card">
    <div class="round-selector-header">
        <h3>📋 Risultati</h3>
        <form method="get" class="round-form">
            <input type="hidden" name="tab" value="league">
            <label for="view_round">Giornata:</label>
            <select name="view_round" id="view_round" onchange="this.form.submit()" class="round-select">
                <?php for($r=0; $r < count($g['results']); $r++): ?>
                    <option value="<?= $r ?>" <?= $r==$view_round ? 'selected' : '' ?>>
                        Giornata <?= $r+1 ?>
                    </option>
                <?php endfor; ?>
            </select>
        </form>
    </div>

    <?php if(isset($g['results'][$view_round])): ?>
    <div class="matches-grid">
        <?php
        $matches = $g['results'][$view_round];
        foreach($matches as $m):
            $parts = explode(" - ", str_replace(" ", " ", $m));
            // Parse: "TeamA G1 - G2 TeamB"
            preg_match('/^(.+?) (\d+) - (\d+) (.+)$/', $m, $pm);
            $teamA = $pm[1] ?? '?';
            $scoreA = $pm[2] ?? '?';
            $scoreB = $pm[3] ?? '?';
            $teamB = $pm[4] ?? '?';
            $winA = (int)$scoreA > (int)$scoreB;
            $winB = (int)$scoreB > (int)$scoreA;
        ?>
        <div class="match-card">
            <div class="match-team <?= $winA ? 'winner' : ($winB ? 'loser' : 'draw') ?>">
                <?= htmlspecialchars($teamA) ?>
            </div>
            <div class="match-score">
                <span class="score <?= $winA ? 'score-win' : '' ?>"><?= $scoreA ?></span>
                <span class="score-sep">—</span>
                <span class="score <?= $winB ? 'score-win' : '' ?>"><?= $scoreB ?></span>
            </div>
            <div class="match-team <?= $winB ? 'winner' : ($winA ? 'loser' : 'draw') ?>">
                <?= htmlspecialchars($teamB) ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>
<?php else: ?>
<div class="card empty-state">
    <div class="empty-icon">📅</div>
    <p>Nessuna partita ancora giocata.<br>Clicca "Gioca Giornata" per iniziare!</p>
</div>
<?php endif; ?>

<!-- CLASSIFICA -->
<div class="card">
    <h3>📊 Classifica</h3>
    <div class="table-wrap">
    <table class="standings-table">
        <thead>
        <tr>
            <th class="col-pos">#</th>
            <th class="col-team">Squadra</th>
            <th>PG</th><th>V</th><th>N</th><th>P</th>
            <th>GF</th><th>GS</th><th>DR</th>
            <th class="col-pts">Pt</th>
            <th class="col-form">Forma</th>
        </tr>
        </thead>
        <tbody>
        <?php
        $teams=$g['teams'] ?? [];
        uasort($teams,function($a,$b){
            $drA=$a['gf']-$a['gs'];
            $drB=$b['gf']-$b['gs'];
            return $b['pt']<=>$a['pt'] ?: $drB<=>$drA;
        });
        $pos=1;
        $total=count($teams);
        foreach($teams as $n=>$t):
            $pg=$t['w']+$t['d']+$t['l'];
            $dr=$t['gf']-$t['gs'];
            $zone="";
            if($pos==1) $zone="champion";
            elseif($pos<=4) $zone="top";
            elseif($pos>=$total-2) $zone="bottom";
            $drStr = ($dr > 0 ? "+" : "") . $dr;
        ?>
        <tr class="<?= $zone ?>">
            <td class="pos-cell">
                <?php if($pos==1): ?><span class="pos-badge gold"><?= $pos ?></span>
                <?php elseif($pos<=4): ?><span class="pos-badge green"><?= $pos ?></span>
                <?php elseif($pos>=$total-2): ?><span class="pos-badge red"><?= $pos ?></span>
                <?php else: ?><span class="pos-plain"><?= $pos ?></span><?php endif; ?>
            </td>
            <td class="team-name-cell"><?= htmlspecialchars($n) ?></td>
            <td><?= $pg ?></td>
            <td><?= $t['w'] ?></td>
            <td><?= $t['d'] ?></td>
            <td><?= $t['l'] ?></td>
            <td><?= $t['gf'] ?></td>
            <td><?= $t['gs'] ?></td>
            <td class="<?= $dr>0 ? 'dr-pos' : ($dr<0 ? 'dr-neg' : '') ?>"><?= $drStr ?></td>
            <td class="pts-cell"><?= $t['pt'] ?></td>
            <td class="form-cell">
                <?php
                $form = isset($t['form']) ? array_slice($t['form'], -5) : [];
                foreach($form as $f):
                ?>
                <span class="form-pill <?= $f ?>"><?= $f ?></span>
                <?php endforeach; ?>
            </td>
        </tr>
        <?php $pos++; endforeach; ?>
        </tbody>
    </table>
    </div>

    <div class="legend">
        <span class="legend-item"><span class="dot gold"></span> Campione</span>
        <span class="legend-item"><span class="dot green"></span> Champions Zone</span>
        <span class="legend-item"><span class="dot red"></span> Retrocessione</span>
    </div>
</div>

<?php endif; // tab==league ?>

<?php if($tab=="cup"): ?>

<div class="card">
    <div class="cup-header">
        <h3>🥇 Coppa</h3>
        <form method="post" style="display:inline">
            <button name="cup_start" class="btn-primary">🔀 Avvia / Ricomincia</button>
        </form>
    </div>

    <?php if($g['cup_winner']): ?>
    <div class="cup-winner-banner">
        <div class="trophy-icon">🏆</div>
        <div class="winner-label">VINCITORE DELLA COPPA</div>
        <div class="winner-name"><?= htmlspecialchars($g['cup_winner']) ?></div>
    </div>
    <?php elseif(is_array($g['cup']) && !empty($g['cup'])): ?>
    <div class="cup-next-action">
        <p class="cup-info">Turno <?= $g['cup_round'] ?> — <?= getRoundLabel(count($g['cup'])) ?> (<?= count($g['cup']) ?> partite)</p>
        <form method="post">
            <button name="cup_play" class="btn-primary">▶ Gioca <?= getRoundLabel(count($g['cup'])) ?></button>
        </form>
    </div>
    <?php else: ?>
    <div class="empty-state">
        <div class="empty-icon">🏆</div>
        <p>Clicca "Avvia Coppa" per iniziare il torneo ad eliminazione diretta.</p>
    </div>
    <?php endif; ?>
</div>

<?php
// ===== CLASSIC BRACKET VISUALIZATION =====
if(!empty($g['bracket_initial'])):

// Collect all slot data: for each round, for each slot, what team is there and the result
// bracket_initial = 32 teams (padded to pow2), pairs = R1 matches
// bracket_winners[1] = winners of R1, etc.

$allTeams = $g['bracket_initial'];
$totalSlots = count($allTeams); // 32
$numRounds = (int)log($totalSlots, 2); // 5 for 32 teams

// Build rounds array: rounds[r][matchIdx] = [home, away, result, winner]
function getBracketSlots($allTeams) {
    global $g;
    $rounds = [];
    $current = $allTeams;

    for($r = 0; $r < (int)log(count($allTeams),2); $r++) {
        $rNum = $r + 1;
        $pairs = array_chunk($current, 2);
        $roundMatches = [];
        $nextTeams = [];

        foreach($pairs as $mIdx => $pair) {
            $home = $pair[0] ?? 'BYE';
            $away = $pair[1] ?? 'BYE';
            $result = null;
            $winner = null;

            if(isset($g['cup_results'][$rNum][$mIdx])) {
                $result = $g['cup_results'][$rNum][$mIdx];
                if(strpos($result, '(bye)') !== false) {
                    $winner = ($home === 'BYE') ? $away : $home;
                } else {
                    preg_match('/^(.+?) (\d+) - (\d+) (.+?)( \(dts\))?$/', $result, $rp);
                    if($rp) $winner = ((int)$rp[2] >= (int)$rp[3]) ? trim($rp[1]) : trim($rp[4]);
                }
            }

            $roundMatches[] = compact('home','away','result','winner');
            if($winner) $nextTeams[] = $winner;
            else $nextTeams[] = '?';
        }

        $rounds[] = $roundMatches;
        $current = $nextTeams;
    }
    return $rounds;
}

$bracketSlots = getBracketSlots($allTeams);
$numRounds = count($bracketSlots);

// Layout constants
$slotW = 160;   // width of each team slot box
$slotH = 28;    // height of each team row
$matchH = $slotH * 2 + 2; // total match height (two rows + border)
$colW = 220;    // horizontal space per round
$topPad = 50;   // top padding for labels
$leftPad = 10;

// For round r (0-indexed), number of matches = totalSlots / 2^(r+1)
// Spacing between matches doubles each round
function matchYCenter($round, $matchIdx, $totalSlots, $slotH, $topPad) {
    $matchesInRound = $totalSlots / pow(2, $round + 1);
    $spacing = ($totalSlots / $matchesInRound) * $slotH * 1.2;
    $firstCenter = $topPad + ($spacing / 2) - $slotH;
    return $firstCenter + $matchIdx * $spacing;
}

// SVG dimensions
$svgWidth = $leftPad + $colW * $numRounds + $slotW + 20;
$svgHeight = $topPad + $totalSlots * $slotH * 1.2 + 40;

$roundLabels = [];
for($r=0;$r<$numRounds;$r++){
    $n = count($bracketSlots[$r]);
    if($n >= 16) $roundLabels[$r] = "Primo Turno";
    elseif($n >= 8) $roundLabels[$r] = "Ottavi";
    elseif($n >= 4) $roundLabels[$r] = "Quarti";
    elseif($n == 2) $roundLabels[$r] = "Semifinale";
    else $roundLabels[$r] = "Finale";
}
?>

<div class="card bracket-card">
    <div class="cup-header" style="margin-bottom:16px">
        <h3>📐 Tabellone Eliminazione Diretta</h3>
    </div>
    <div class="bracket-scroll">
    <svg class="bracket-svg"
         width="<?= $svgWidth ?>"
         height="<?= $svgHeight ?>"
         viewBox="0 0 <?= $svgWidth ?> <?= $svgHeight ?>"
         xmlns="http://www.w3.org/2000/svg">

    <defs>
        <filter id="glow">
            <feGaussianBlur stdDeviation="2" result="blur"/>
            <feMerge><feMergeNode in="blur"/><feMergeNode in="SourceGraphic"/></feMerge>
        </filter>
    </defs>

    <?php
    // Draw round labels
    for($r = 0; $r < $numRounds; $r++):
        $x = $leftPad + $r * $colW + $slotW/2;
    ?>
    <text x="<?= $x ?>" y="22"
          text-anchor="middle"
          font-family="'Exo 2',sans-serif"
          font-size="11"
          font-weight="700"
          letter-spacing="1.5"
          fill="#22c55e"
          text-transform="uppercase">
        <?= strtoupper($roundLabels[$r]) ?>
    </text>
    <line x1="<?= $leftPad + $r*$colW ?>" y1="30"
          x2="<?= $leftPad + $r*$colW + $slotW ?>" y2="30"
          stroke="#22c55e" stroke-width="1" opacity="0.4"/>
    <?php endfor; ?>

    <?php
    // Draw each round
    for($r = 0; $r < $numRounds; $r++):
        $matches = $bracketSlots[$r];
        $colX = $leftPad + $r * $colW;

        foreach($matches as $mIdx => $m):
            $cy = matchYCenter($r, $mIdx, $totalSlots, $slotH, $topPad);
            $isDone = $m['result'] !== null;
            $isBye = $isDone && strpos($m['result'], '(bye)') !== false;

            $homeWon = $isDone && $m['winner'] === $m['home'];
            $awayWon = $isDone && $m['winner'] === $m['away'];

            $homeIsBye = $m['home'] === 'BYE';
            $awayIsBye = $m['away'] === 'BYE';

            // Box colors
            $boxStroke = $isDone ? '#334155' : '#1e293b';
            $homeFill  = $homeWon ? '#0f2d1a' : '#111827';
            $awayFill  = $awayWon ? '#0f2d1a' : '#111827';
            $homeText  = $homeWon ? '#22c55e' : ($isDone && !$homeWon ? '#475569' : '#e2e8f0');
            $awayText  = $awayWon ? '#22c55e' : ($isDone && !$awayWon ? '#475569' : '#e2e8f0');

            if($homeIsBye || $awayIsBye){
                $homeFill = '#0c1220'; $awayFill = '#0c1220';
                $homeText = '#334155'; $awayText = '#334155';
            }
    ?>

    <!-- Match R<?=$r?> M<?=$mIdx?> -->
    <!-- Home box -->
    <rect x="<?= $colX ?>" y="<?= $cy ?>"
          width="<?= $slotW ?>" height="<?= $slotH ?>"
          rx="3" ry="3"
          fill="<?= $homeFill ?>"
          stroke="<?= $homeWon ? '#22c55e' : $boxStroke ?>"
          stroke-width="<?= $homeWon ? '1.5' : '1' ?>"/>

    <!-- Away box -->
    <rect x="<?= $colX ?>" y="<?= $cy + $slotH + 1 ?>"
          width="<?= $slotW ?>" height="<?= $slotH ?>"
          rx="3" ry="3"
          fill="<?= $awayFill ?>"
          stroke="<?= $awayWon ? '#22c55e' : $boxStroke ?>"
          stroke-width="<?= $awayWon ? '1.5' : '1' ?>"/>

    <!-- Score badge (right side of boxes) -->
    <?php if($isDone && !$isBye):
        preg_match('/^(.+?) (\d+) - (\d+) (.+?)( \(dts\))?$/', $m['result'], $rp);
        $sc1 = $rp[2] ?? '';
        $sc2 = $rp[3] ?? '';
        $extra = !empty($rp[5]) ? '*' : '';
    ?>
    <rect x="<?= $colX + $slotW - 24 ?>" y="<?= $cy + 4 ?>"
          width="20" height="<?= $slotH - 8 ?>"
          rx="2" fill="<?= $homeWon ? '#16a34a' : '#1e293b' ?>"/>
    <text x="<?= $colX + $slotW - 14 ?>" y="<?= $cy + $slotH/2 + 4 ?>"
          text-anchor="middle"
          font-family="'Exo 2',sans-serif" font-size="11" font-weight="900"
          fill="<?= $homeWon ? '#fff' : '#94a3b8' ?>"><?= $sc1 ?><?= $extra ?></text>

    <rect x="<?= $colX + $slotW - 24 ?>" y="<?= $cy + $slotH + 5 ?>"
          width="20" height="<?= $slotH - 8 ?>"
          rx="2" fill="<?= $awayWon ? '#16a34a' : '#1e293b' ?>"/>
    <text x="<?= $colX + $slotW - 14 ?>" y="<?= $cy + $slotH*1.5 + 5 ?>"
          text-anchor="middle"
          font-family="'Exo 2',sans-serif" font-size="11" font-weight="900"
          fill="<?= $awayWon ? '#fff' : '#94a3b8' ?>"><?= $sc2 ?></text>
    <?php endif; ?>

    <!-- Home team name -->
    <text x="<?= $colX + 8 ?>" y="<?= $cy + $slotH/2 + 4 ?>"
          font-family="'Rajdhani',sans-serif"
          font-size="<?= $homeIsBye ? '10' : '12' ?>"
          font-weight="<?= $homeWon ? '700' : '600' ?>"
          fill="<?= $homeText ?>"><?= htmlspecialchars(mb_strimwidth($m['home'], 0, 16, '…')) ?></text>

    <!-- Away team name -->
    <text x="<?= $colX + 8 ?>" y="<?= $cy + $slotH + 1 + $slotH/2 + 4 ?>"
          font-family="'Rajdhani',sans-serif"
          font-size="<?= $awayIsBye ? '10' : '12' ?>"
          font-weight="<?= $awayWon ? '700' : '600' ?>"
          fill="<?= $awayText ?>"><?= htmlspecialchars(mb_strimwidth($m['away'], 0, 16, '…')) ?></text>

    <?php
    // Connecting line to next round (not for last round)
    if($r < $numRounds - 1):
        $midY = $cy + $slotH + 0.5; // middle between two team rows
        $matchMidY = $cy + $matchH / 2; // vertical center of this whole match
        $nextR = $r + 1;
        $nextMIdx = (int)floor($mIdx / 2);
        $nextCy = matchYCenter($nextR, $nextMIdx, $totalSlots, $slotH, $topPad);
        $nextMidY = $nextCy + $matchH / 2;
        $fromX = $colX + $slotW;
        $toX = $leftPad + $nextR * $colW;
        $midX = ($fromX + $toX) / 2;
        $lineColor = $isDone ? '#334155' : '#1e293b';
    ?>
    <!-- Connector from match R<?=$r?> M<?=$mIdx?> -->
    <path d="M <?= $fromX ?> <?= $matchMidY ?>
             H <?= $midX ?>
             V <?= $nextMidY ?>
             H <?= $toX ?>"
          fill="none"
          stroke="<?= $lineColor ?>"
          stroke-width="1.5"
          stroke-linecap="round"
          stroke-linejoin="round"/>
    <?php endif; ?>

    <?php endforeach; // matches ?>
    <?php endfor; // rounds ?>

    <?php if($g['cup_winner']): ?>
    <!-- Winner trophy -->
    <?php
    $lastR = $numRounds - 1;
    $finCy = matchYCenter($lastR, 0, $totalSlots, $slotH, $topPad);
    $trophyX = $leftPad + ($numRounds) * $colW - 30;
    $trophyY = $finCy + $slotH;
    ?>
    <text x="<?= $trophyX ?>" y="<?= $trophyY ?>"
          font-size="28" text-anchor="middle">🏆</text>
    <text x="<?= $trophyX ?>" y="<?= $trophyY + 20 ?>"
          font-family="'Exo 2',sans-serif" font-size="11"
          font-weight="900" fill="#f59e0b" text-anchor="middle"
          letter-spacing="1">
        <?= htmlspecialchars(mb_strimwidth($g['cup_winner'], 0, 18, '…')) ?>
    </text>
    <?php endif; ?>

    </svg>
    </div>

    <?php if($g['cup_winner']): ?>
    <div class="cup-winner-banner" style="margin-top:16px">
        <div class="trophy-icon">🏆</div>
        <div class="winner-label">VINCITORE DELLA COPPA</div>
        <div class="winner-name"><?= htmlspecialchars($g['cup_winner']) ?></div>
    </div>
    <?php endif; ?>

</div>
<?php endif; // bracket_initial ?>

<?php endif; // tab==cup ?>

</div><!-- /container -->

<footer class="footer">
    <span>⚽ Manager MAX — <?= date('Y') ?></span>
</footer>

</body>
</html>
