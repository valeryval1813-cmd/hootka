# Hootka!

Juego de cuestionarios multijugador para una red local. Requiere Apache y PHP 8.1+ en Laragon. No requiere Composer ni MySQL. Las salas se guardan en `storage/`, creado automáticamente por PHP.

## Ejecutar

1. Iniciar Apache en Laragon.
2. En la terminal: `cd C:\laragon\www` y `git clone https://github.com/valeryval1813-cmd/hootka.git` (solo la primera vez).
3. Abrir http://localhost/hootka/.
4. Crear una partida, editar preguntas y compartir el PIN.
5. En otros equipos conectados a la misma red, abrir `http://IP-DE-LA-PC/hootka/` y unirse con el PIN. Si Apache usa otro puerto, incluirlo en la URL. Permitir Apache en el firewall para redes privadas si hace falta.
6. Iniciar la partida cuando haya jugadores. El anfitrión controla el avance. Se muestran resultados después de cada pregunta y el ranking final.

Para probar en la misma PC, usar otro navegador o ventana privada para el participante. Para actualizar, ejecutar `git pull` dentro de la carpeta `hootka`.

Los datos se almacenan localmente; no es un servicio público de Internet. No subir información personal ni claves al repositorio.
