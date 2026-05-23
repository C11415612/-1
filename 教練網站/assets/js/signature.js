document.addEventListener('DOMContentLoaded', function() {
    setTimeout(initSignaturePad, 100);
});

window.addEventListener('resize', function() {
    setTimeout(initSignaturePad, 50);
});

let signaturePadInitialized = false;
let signatureCtx = null;
let signatureCanvas = null;

function initSignaturePad() {
    const canvas = document.getElementById('signature-pad');
    if (!canvas) return;
    
    const rect = canvas.getBoundingClientRect();
    if (rect.width === 0 || rect.height === 0) return;

    signatureCanvas = canvas;
    const ctx = canvas.getContext('2d');
    signatureCtx = ctx;
    const hiddenInput = document.getElementById('signature-data');
    const clearBtn = document.getElementById('clear-signature');
    
    function resize() {
        const ratio = Math.max(window.devicePixelRatio || 1, 1);
        const rect = canvas.getBoundingClientRect();
        if (rect.width === 0 || rect.height === 0) return;
        
        canvas.width = rect.width * ratio;
        canvas.height = rect.height * ratio;
        ctx.scale(ratio, ratio);
        ctx.strokeStyle = '#000';
        ctx.lineWidth = 3;
        ctx.lineCap = 'round';
        ctx.lineJoin = 'round';
    }
    resize();

    let isDrawing = false;
    let lastX = 0;
    let lastY = 0;

    function getPos(event) {
        const rect = canvas.getBoundingClientRect();
        let clientX = event.clientX;
        let clientY = event.clientY;

        if (event.touches && event.touches.length > 0) {
            clientX = event.touches[0].clientX;
            clientY = event.touches[0].clientY;
        }

        return {
            x: clientX - rect.left,
            y: clientY - rect.top
        };
    }

    function startDraw(e) {
        if (e.type !== 'mousedown') e.preventDefault();
        isDrawing = true;
        const pos = getPos(e);
        lastX = pos.x;
        lastY = pos.y;
    }

    function moveDraw(e) {
        if (!isDrawing) return;
        if (e.type !== 'mousemove') e.preventDefault();
        
        const pos = getPos(e);
        ctx.beginPath();
        ctx.moveTo(lastX, lastY);
        ctx.lineTo(pos.x, pos.y);
        ctx.strokeStyle = '#000';
        ctx.lineWidth = 3;
        ctx.lineCap = 'round';
        ctx.stroke();
        
        lastX = pos.x;
        lastY = pos.y;
    }

    function endDraw() {
        if (isDrawing) {
            isDrawing = false;
            if (hiddenInput) {
                hiddenInput.value = canvas.toDataURL();
            }
        }
    }

    if (canvas.dataset.bindEvents === 'true') {
        signaturePadInitialized = true;
        return;
    }
    canvas.dataset.bindEvents = 'true';

    canvas.addEventListener('mousedown', startDraw);
    canvas.addEventListener('touchstart', startDraw, {passive: false});
    canvas.addEventListener('mousemove', moveDraw);
    canvas.addEventListener('touchmove', moveDraw, {passive: false});
    window.addEventListener('mouseup', endDraw);
    canvas.addEventListener('touchend', endDraw);
    canvas.addEventListener('touchcancel', endDraw);

    if (clearBtn && !clearBtn.dataset.bindEvents) {
        clearBtn.dataset.bindEvents = 'true';
        clearBtn.addEventListener('click', (e) => {
            e.preventDefault();
            ctx.clearRect(0, 0, canvas.width, canvas.height);
            if (hiddenInput) hiddenInput.value = '';
        });
    }
    
    signaturePadInitialized = true;
}
