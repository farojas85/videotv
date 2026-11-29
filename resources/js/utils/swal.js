import Swal from 'sweetalert2';

export const DarkSwal = Swal.mixin({
    background: '#181818',
    color: '#ffffff',
    confirmButtonColor: '#e50914',
    cancelButtonColor: '#333333',
    customClass: {
        popup: 'border border-secondary border-opacity-25 rounded-3 shadow-lg',
    },
});

export const Toast = DarkSwal.mixin({
    toast: true,
    position: 'bottom-end',
    showConfirmButton: false,
    timer: 2600,
    timerProgressBar: true,
});
