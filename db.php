<?php
$conn = new mysqli("localhost","root","","campionato");

if($conn->connect_error){
    die("Errore DB: ".$conn->connect_error);
}
?>