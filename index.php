<?php
// --- CONFIGURACIÓN ---
$archivo_historial = "historial_global.json"; // Historial público (opcional)
$archivo_usuarios = "usuarios_registrados.txt"; // Para llevar control de usuarios

// --- LÓGICA PRINCIPAL ---

// 1. SI LA APP ENVÍA UN MENSAJE (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nombre = strip_tags($_POST['nombre']);
    $mensaje = strip_tags($_POST['mensaje']);
    $canal_usuario = isset($_POST['canal']) ? strip_tags($_POST['canal']) : generarCanalUsuario($nombre);

    if (!empty($nombre) && !empty($mensaje)) {
        
        // A) GUARDAR EN EL HISTORIAL GLOBAL (opcional)
        guardarEnHistorial($nombre, $mensaje);
        
        // B) REGISTRAR AL USUARIO SI NO EXISTE
        registrarUsuario($nombre, $canal_usuario);
        
        // C) MANDAR NOTIFICACIÓN AL CANAL PERSONAL DEL USUARIO
        // (Así otros pueden suscribirse a este canal específico)
        $url_ntfy = "https://ntfy.sh/" . $canal_usuario;
        $opciones = [
            'http' => [
                'method'  => 'POST',
                'header'  => "Title: $nombre (Koinonía)\nTags: loudspeaker\n",
                'content' => $mensaje
            ]
        ];
        $contexto = stream_context_create($opciones);
        file_get_contents($url_ntfy, false, $contexto);
        
        echo "MENSAJE_ENVIADO_CANAL:" . $canal_usuario;
    }
} 

// 2. SI LA APP PIDE EL HISTORIAL (GET)
elseif (isset($_GET['accion']) && $_GET['accion'] == 'historial') {
    header('Content-Type: application/json');
    if (file_exists($archivo_historial)) {
        echo file_get_contents($archivo_historial);
    } else {
        echo json_encode([["usuario" => "Sistema", "texto" => "¡Bienvenido a Koinonía!", "fecha" => date("H:i")]]);
    }
}

// 3. REGISTRAR NUEVO USUARIO
elseif (isset($_GET['accion']) && $_GET['accion'] == 'registrar') {
    $nombre = strip_tags($_GET['nombre']);
    $canal = isset($_GET['canal']) ? strip_tags($_GET['canal']) : generarCanalUsuario($nombre);
    
    registrarUsuario($nombre, $canal);
    echo "USUARIO_REGISTRADO:" . $canal;
}

// 4. OBTENER LISTA DE USUARIOS ACTIVOS
elseif (isset($_GET['accion']) && $_GET['accion'] == 'usuarios') {
    echo obtenerUsuariosRegistrados();
}

// --- FUNCIONES AUXILIARES ---

function generarCanalUsuario($nombre) {
    // Crear un canal único para cada usuario
    // Ej: koinonia_yesnier_ab123
    $hash = substr(md5($nombre . time()), 0, 8);
    return "koinonia_" . strtolower(str_replace(' ', '_', $nombre)) . "_" . $hash;
}

function registrarUsuario($nombre, $canal) {
    global $archivo_usuarios;
    
    $usuarios = [];
    if (file_exists($archivo_usuarios)) {
        $usuarios = json_decode(file_get_contents($archivo_usuarios), true);
    }
    
    // Verificar si el usuario ya existe
    $existe = false;
    foreach ($usuarios as &$usuario) {
        if ($usuario['nombre'] == $nombre) {
            $usuario['ultima_conexion'] = time();
            $existe = true;
            break;
        }
    }
    
    // Si no existe, agregarlo
    if (!$existe) {
        $usuarios[] = [
            'nombre' => $nombre,
            'canal' => $canal,
            'registro' => time(),
            'ultima_conexion' => time()
        ];
    }
    
    file_put_contents($archivo_usuarios, json_encode($usuarios));
}

function guardarEnHistorial($nombre, $mensaje) {
    global $archivo_historial;
    
    $historial = file_exists($archivo_historial) ? 
                 json_decode(file_get_contents($archivo_historial), true) : [];
    
    $nuevo_mensaje = [
        "usuario" => $nombre,
        "texto" => $mensaje,
        "fecha" => date("H:i")
    ];
    
    array_unshift($historial, $nuevo_mensaje);
    $historial = array_slice($historial, 0, 50); // Mantener últimos 50
    
    file_put_contents($archivo_historial, json_encode($historial));
}

function obtenerUsuariosRegistrados() {
    global $archivo_usuarios;
    
    if (file_exists($archivo_usuarios)) {
        $usuarios = json_decode(file_get_contents($archivo_usuarios), true);
        
        // Filtrar usuarios activos (últimas 24 horas)
        $usuarios_activos = [];
        foreach ($usuarios as $usuario) {
            if (time() - $usuario['ultima_conexion'] < 86400) { // 24 horas
                $usuarios_activos[] = $usuario;
            }
        }
        
        return json_encode($usuarios_activos);
    }
    
    return json_encode([]);
}

// Página por defecto
if (!isset($_GET['accion']) && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo "<h1>Servidor Koinonía</h1>";
    echo "<p>App de chat grupal usando NTFY</p>";
    echo "<p>Usuarios activos: " . count(json_decode(obtenerUsuariosRegistrados(), true)) . "</p>";
}
?>
