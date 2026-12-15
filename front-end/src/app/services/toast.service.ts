import { Injectable } from '@angular/core';

@Injectable({ providedIn: 'root' })
export class ToastService {
  showError(message: string, title = 'Erro') {
    this.showToast(message, title, 'bg-danger text-white');
  }

  showSuccess(message: string, title = 'Sucesso') {
    this.showToast(message, title, 'bg-success text-white');
  }

  private showToast(message: string, title: string, className: string) {
    const toastContainer = document.getElementById('toastContainer');
    if (!toastContainer) return;

    const toastEl = document.createElement('div');
    toastEl.className = `toast ${className}`;
    toastEl.setAttribute('role', 'alert');
    toastEl.setAttribute('aria-live', 'assertive');
    toastEl.setAttribute('aria-atomic', 'true');

    // VULN-AP2042-003: a mensagem pode conter texto ecoado pelo backend
    // (ex.: mensagens de validação que repetem input do usuário). Monta o
    // toast via API de DOM com textContent — nada é interpretado como HTML.
    const header = document.createElement('div');
    header.className = `toast-header ${className}`;

    const titleEl = document.createElement('strong');
    titleEl.className = 'me-auto';
    titleEl.textContent = title;

    const closeButton = document.createElement('button');
    closeButton.type = 'button';
    closeButton.className = 'btn-close';
    closeButton.setAttribute('data-bs-dismiss', 'toast');
    closeButton.setAttribute('aria-label', 'Fechar');

    header.appendChild(titleEl);
    header.appendChild(closeButton);

    const body = document.createElement('div');
    body.className = 'toast-body';
    body.textContent = message;

    toastEl.appendChild(header);
    toastEl.appendChild(body);

    toastContainer.appendChild(toastEl);
    const toastBootstrap = new (window as any).bootstrap.Toast(toastEl, { delay: 5000 });
    toastBootstrap.show();

    toastEl.addEventListener('hidden.bs.toast', () => {
      toastEl.remove();
    });
  }
}
