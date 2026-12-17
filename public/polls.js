'use strict';

document.querySelectorAll('form[data-confirm]').forEach(form => {
    form.addEventListener('submit', event => {
        if (!window.confirm(form.dataset.confirm)) event.preventDefault();
    });
});

const editor = document.querySelector('[data-poll-editor]');
if (editor) {
    const state = JSON.parse(editor.querySelector('[data-editor-state]').textContent);
    const emptyOption = () => ({text: ''});
    const newQuestion = () => ({
        type: 'single', text: '', required: true, min_choices: '1',
        max_choices: '2', scale_max: '5', options: [emptyOption(), emptyOption()],
    });
    const questions = Object.values(state.questions || {}).filter(question => question && typeof question === 'object');
    const list = editor.querySelector('[data-questions]');
    const questionTemplate = editor.querySelector('[data-question-template]');
    const optionTemplate = editor.querySelector('[data-option-template]');
    const errorAt = key => (state.errors[key] || []).join(' ');
    if (questions.length === 0 && state.draft) questions.push(newQuestion());

    function render(focusSelector) {
        list.replaceChildren();
        questions.forEach((question, index) => {
            question.options = Array.isArray(question.options) ? question.options : [];
            const fragment = questionTemplate.content.cloneNode(true);
            const card = fragment.firstElementChild;
            const key = 'questions.' + index;
            card.dataset.questionIndex = index;
            card.querySelector('[data-number]').textContent = 'Вопрос ' + (index + 1);

            card.querySelectorAll('[data-field]').forEach(input => {
                const field = input.dataset.field;
                if (field === 'required') input.checked = ![false, 0, '0'].includes(question.required);
                else input.value = question[field] ?? newQuestion()[field];
                input.disabled = !state.draft && field !== 'text';

                input.addEventListener('input', () => {
                    question[field] = field === 'required' ? input.checked : input.value;
                    if (field === 'type') {
                        if (question.options.length === 0 && ['single', 'multiple'].includes(question.type)) {
                            question.options = [emptyOption(), emptyOption()];
                        }
                        render('[data-question-index="' + index + '"] [data-field="type"]');
                    }
                });
            });

            card.querySelectorAll('[data-error]').forEach(node => {
                node.textContent = errorAt(key + '.' + node.dataset.error);
            });
            card.querySelectorAll('[data-multiple]').forEach(row => {
                row.hidden = question.type !== 'multiple';
                row.querySelector('input').disabled ||= row.hidden;
            });

            const scale = card.querySelector('[data-scale]');
            scale.hidden = question.type !== 'scale';
            scale.querySelector('select').disabled ||= scale.hidden;

            card.querySelectorAll('[data-move]').forEach(button => {
                const next = index + Number(button.dataset.move);
                button.hidden = !state.reorder;
                button.disabled = next < 0 || next >= questions.length;
                button.addEventListener('click', () => {
                    const [moved] = questions.splice(index, 1);
                    questions.splice(next, 0, moved);
                    clearQuestionErrors();
                    render('[data-question-index="' + next + '"] [data-field="text"]');
                });
            });

            const remove = card.querySelector('[data-remove-question]');
            remove.hidden = !state.draft;
            remove.disabled = questions.length === 1;
            remove.addEventListener('click', () => {
                questions.splice(index, 1);
                clearQuestionErrors();
                render('[data-add-question]');
            });

            const optionsBox = card.querySelector('[data-option-box]');
            optionsBox.hidden = !['single', 'multiple'].includes(question.type);
            if (!optionsBox.hidden) {
                const options = card.querySelector('[data-options]');
                question.options.forEach((option, position) => {
                    const row = optionTemplate.content.cloneNode(true);
                    row.querySelector('[data-option-label]').textContent = 'Вариант ' + (position + 1);
                    const input = row.querySelector('[data-option-text]');
                    input.value = option.text ?? '';
                    input.addEventListener('input', () => { option.text = input.value; });
                    row.querySelector('[data-option-error]').textContent = errorAt(key + '.options.' + position + '.text');
                    const removeOption = row.querySelector('[data-remove-option]');
                    removeOption.hidden = !state.draft;
                    removeOption.disabled = question.options.length <= 2;
                    removeOption.addEventListener('click', () => {
                        question.options.splice(position, 1);
                        clearQuestionErrors();
                        render('[data-question-index="' + index + '"] [data-add-option]');
                    });
                    options.append(row);
                });

                const addOption = card.querySelector('[data-add-option]');
                addOption.hidden = !state.draft;
                addOption.disabled = question.options.length >= 6;
                addOption.addEventListener('click', () => {
                    question.options.push(emptyOption());
                    render('[data-question-index="' + index + '"] .option-row:last-child input');
                });
            }

            list.append(fragment);
        });
        if (focusSelector) editor.querySelector(focusSelector)?.focus();
    }

    function clearQuestionErrors() {
        Object.keys(state.errors).filter(key => key.startsWith('questions.')).forEach(key => delete state.errors[key]);
    }

    editor.querySelector('[data-add-question]')?.addEventListener('click', () => {
        questions.push(newQuestion());
        render('[data-question-index="' + (questions.length - 1) + '"] [data-field="text"]');
    });

    editor.addEventListener('submit', () => {
        const data = questions.map(question => {
            const item = {id: question.id, type: question.type, text: question.text, required: ![false, 0, '0'].includes(question.required)};
            if (['single', 'multiple'].includes(item.type)) item.options = question.options;
            if (item.type === 'multiple') {
                item.min_choices = question.min_choices ?? '1';
                item.max_choices = question.max_choices ?? '2';
            }
            if (item.type === 'scale') item.scale_max = question.scale_max ?? '5';
            return item;
        });
        let input = editor.querySelector('[name="definition"]');
        if (!input) {
            input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'definition';
            editor.append(input);
        }
        input.value = JSON.stringify(data);
    });

    render();
    editor.querySelector('[data-save-poll]').disabled = false;
}

const publicForm = document.querySelector('[data-public-poll]');
if (publicForm) {
    const required = [...publicForm.querySelectorAll('[data-public-question][data-required="1"]')];
    const button = publicForm.querySelector('[data-submit-poll]');
    function disabled() {
        button.disabled = required.some(question => {
            if (question.dataset.kind === 'text') return !question.querySelector('textarea').value.trim();
            return question.querySelectorAll('input:checked').length < Number(question.dataset.min);
        });
    }
    publicForm.addEventListener('formdata', ({ formData }) => {
        const answers = {};
        for (const [name, value] of [...formData]) {
            const field = /^answers\[(\d+)\](\[\])?$/.exec(name);
            if (!field) continue;
            if (field[2]) (answers[field[1]] ??= []).push(value);
            else answers[field[1]] = value;
            formData.delete(name);
        }
        formData.set('answer_payload', JSON.stringify(answers));
    });
    publicForm.addEventListener('input', disabled);
    window.addEventListener('pageshow', disabled);
    disabled();
}

const segments = document.querySelector('[data-segment-form]');
if (segments) {
    const question = segments.querySelector('[data-segment-question]');
    const option = segments.querySelector('[data-segment-option]');
    const groups = [...option.querySelectorAll('optgroup')];
    function filterOptions(reset) {
        const previous = reset ? '' : option.value;
        option.replaceChildren(new Option('Выберите вариант', ''));
        const group = groups.find(item => item.dataset.question === question.value);
        if (group) option.append(group);
        option.value = previous;
        option.disabled = !group;
        option.required = Boolean(group);
    }
    question.addEventListener('change', () => filterOptions(true));
    filterOptions(false);
}
