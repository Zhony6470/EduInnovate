document.addEventListener('DOMContentLoaded', () => {
    const params = new URLSearchParams(window.location.search);
    const cedula = params.get('cedula');
    const form = document.getElementById('edit-professor-form');

    if (!cedula || !form) {
        alert('No se encontró la información del profesor.');
        return;
    }

    cargarProfesor(cedula);

    form.addEventListener('submit', event => {
        event.preventDefault();
        actualizarProfesor(cedula);
    });
});

function cargarProfesor(cedula) {
    fetch(`../php/obtener-profesor.php?cedula=${encodeURIComponent(cedula)}`)
        .then(response => {
            if (!response.ok) {
                throw new Error('No se pudieron cargar los datos del profesor.');
            }
            return response.json();
        })
        .then(profesor => {
            if (!profesor || !profesor.cedula) {
                alert('Profesor no encontrado.');
                return;
            }

            document.getElementById('cedula').value = profesor.cedula;
            document.getElementById('nombre').value = profesor.nombre;
            document.getElementById('apellido').value = profesor.apellido;
            document.getElementById('email').value = profesor.email;
            document.getElementById('telefono').value = profesor.telefono;
        })
        .catch(error => {
            console.error('Error al cargar el profesor:', error);
            alert('No se pudieron cargar los datos del profesor.');
        });
}

function actualizarProfesor(cedula) {
    const datos = {
        nombre: document.getElementById('nombre').value.trim(),
        apellido: document.getElementById('apellido').value.trim(),
        email: document.getElementById('email').value.trim(),
        telefono: document.getElementById('telefono').value.trim()
    };

    fetch(`../php/actualizar-profesor.php?cedula=${encodeURIComponent(cedula)}`, {
        method: 'PUT',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]')?.content || ''
        },
        body: JSON.stringify(datos)
    })
    .then(response => response.json())
    .then(resultado => {
        if (resultado.success) {
            alert(resultado.message);
            window.location.href = 'gestionar-profesores.html';
        } else {
            alert(resultado.message || 'No se pudieron guardar los cambios.');
        }
    })
    .catch(error => {
        console.error('Error al actualizar el profesor:', error);
        alert('No se pudieron guardar los cambios.');
    });
}
