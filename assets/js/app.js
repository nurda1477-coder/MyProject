"use strict";

document.addEventListener("DOMContentLoaded", () => {
    const menuButton = document.querySelector("[data-menu-toggle]");
    const sidebar = document.getElementById("app-sidebar");

    if (menuButton && sidebar) {
        menuButton.addEventListener("click", () => {
            const isOpen = sidebar.classList.toggle("is-open");
            menuButton.setAttribute("aria-expanded", String(isOpen));
        });

        document.addEventListener("keydown", (event) => {
            if (event.key === "Escape" && sidebar.classList.contains("is-open")) {
                sidebar.classList.remove("is-open");
                menuButton.setAttribute("aria-expanded", "false");
                menuButton.focus();
            }
        });
    }

    const expenseGroup = document.querySelector("[data-expense-group]");
    const expensePayer = document.querySelector("[data-expense-payer]");
    const splitMethod = document.getElementById("split_method");
    const expenseAmount = document.getElementById("amount");
    const splitPreview = document.querySelector("[data-split-preview]");

    if (expenseGroup && expensePayer && splitMethod instanceof HTMLSelectElement) {
        const syncExpenseForm = () => {
            const selectedGroup = expenseGroup.value;
            Array.from(expensePayer.options).forEach((option) => {
                option.hidden = option.dataset.groupId !== selectedGroup;
                option.disabled = option.hidden;
            });
            if (expensePayer.selectedOptions[0]?.dataset.groupId !== selectedGroup) {
                const nextPayer = Array.from(expensePayer.options).find((option) => option.dataset.groupId === selectedGroup);
                if (nextPayer) {
                    expensePayer.value = nextPayer.value;
                }
            }

            const selectedPayer = expensePayer.value;
            const participants = Array.from(document.querySelectorAll("[data-participant-group]"));
            participants.forEach((row) => {
                const isActiveGroup = row.dataset.participantGroup === selectedGroup;
                row.hidden = !isActiveGroup;
                const checkbox = row.querySelector("[data-expense-participant]");
                const exactShare = row.querySelector("[data-exact-share]");
                const percentShare = row.querySelector("[data-percent-share]");
                if (!(checkbox instanceof HTMLInputElement) || !(exactShare instanceof HTMLInputElement) || !(percentShare instanceof HTMLInputElement)) {
                    return;
                }

                const isParticipant = isActiveGroup && (checkbox.checked || checkbox.value === selectedPayer);
                exactShare.disabled = !isParticipant || splitMethod.value !== "exact";
                percentShare.disabled = !isParticipant || splitMethod.value !== "percent";
                exactShare.name = isParticipant ? "exact_amounts[]" : "";
                percentShare.name = isParticipant ? "percent_values[]" : "";
                exactShare.required = isParticipant && splitMethod.value === "exact";
                percentShare.required = isParticipant && splitMethod.value === "percent";
            });

            const shareRows = participants
                .filter((row) => row.dataset.participantGroup === selectedGroup)
                .filter((row) => {
                    const checkbox = row.querySelector("[data-expense-participant]");
                    return checkbox instanceof HTMLInputElement && (checkbox.checked || checkbox.value === selectedPayer);
                })
                .sort((left, right) => Number(left.dataset.userId) - Number(right.dataset.userId));
            shareRows.forEach((row) => {
                const fields = row.querySelector("[data-share-fields]");
                if (fields) {
                    fields.classList.toggle("is-visible", splitMethod.value !== "equal");
                }
            });

            if (splitPreview && expenseAmount instanceof HTMLInputElement) {
                const cents = Math.round(Number(expenseAmount.value) * 100);
                const count = shareRows.length;
                if (splitMethod.value === "equal" && cents > 0 && count > 0) {
                    const base = Math.floor(cents / count);
                    const remainder = cents % count;
                    splitPreview.textContent = `Предварительно: ${count} долей — ${((base + (remainder ? 1 : 0)) / 100).toFixed(2)} ${document.getElementById("currency")?.value || ""} на участника (остаток распределяется по 1 копейке).`;
                } else if (splitMethod.value === "exact") {
                    splitPreview.textContent = "Укажите точную долю каждому участнику; сумма долей должна совпасть с расходом.";
                } else if (splitMethod.value === "percent") {
                    splitPreview.textContent = "Укажите проценты для участников; итог должен составлять 100%.";
                } else {
                    splitPreview.textContent = "Выберите участников, чтобы увидеть предварительный расчёт.";
                }
            }
        };

        expenseGroup.addEventListener("change", syncExpenseForm);
        expensePayer.addEventListener("change", syncExpenseForm);
        splitMethod.addEventListener("change", syncExpenseForm);
        expenseAmount?.addEventListener("input", syncExpenseForm);
        document.getElementById("currency")?.addEventListener("input", syncExpenseForm);
        document.querySelectorAll("[data-expense-participant]").forEach((checkbox) => {
            checkbox.addEventListener("change", syncExpenseForm);
        });
        syncExpenseForm();
    }

    const paymentGroup = document.querySelector("[data-payment-group]");
    const paymentReceiver = document.querySelector("[data-payment-receiver]");
    if (paymentGroup instanceof HTMLSelectElement && paymentReceiver instanceof HTMLSelectElement) {
        const syncPaymentReceiver = () => {
            Array.from(paymentReceiver.options).forEach((option) => {
                option.hidden = option.dataset.groupId !== paymentGroup.value;
                option.disabled = option.hidden;
            });
            if (paymentReceiver.selectedOptions[0]?.dataset.groupId !== paymentGroup.value) {
                const nextReceiver = Array.from(paymentReceiver.options).find((option) => option.dataset.groupId === paymentGroup.value);
                if (nextReceiver) {
                    paymentReceiver.value = nextReceiver.value;
                }
            }
        };
        paymentGroup.addEventListener("change", syncPaymentReceiver);
        syncPaymentReceiver();
    }

    document.querySelectorAll("[data-password-toggle]").forEach((button) => {
        button.addEventListener("click", () => {
            const input = document.getElementById(button.getAttribute("aria-controls"));
            if (!(input instanceof HTMLInputElement)) {
                return;
            }
            const shouldShow = input.type === "password";
            input.type = shouldShow ? "text" : "password";
            button.setAttribute("aria-pressed", String(shouldShow));
            button.textContent = shouldShow ? "Скрыть" : "Показать";
        });
    });

    document.querySelectorAll("[data-dismiss]").forEach((button) => {
        button.addEventListener("click", () => {
            button.closest("[role='status'], .notice, .alert")?.remove();
        });
    });

    document.querySelectorAll("form[data-confirm]").forEach((form) => {
        form.addEventListener("submit", (event) => {
            if (!window.confirm(form.getAttribute("data-confirm") || "Подтвердить действие?")) {
                event.preventDefault();
            }
        });
    });
});
