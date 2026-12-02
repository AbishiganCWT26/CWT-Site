document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('postForm');
    const hiddenInput = document.getElementById('insightContent');
    const hiddenTags = document.getElementById('hashtags_hidden');
    const tagContainer = document.getElementById('tag_container');
    const tagInput = document.getElementById('hashtag_input');
    const frame = document.getElementById('insightEditorFrame');
    const status = document.getElementById('insightEditorStatus');
    const imageTools = document.getElementById('insightImageTools');
    const imageWidth = document.getElementById('insightImageWidth');
    const imageWidthValue = document.getElementById('insightImageWidthValue');
    const fileInput = document.getElementById('insightInlineImage');
    const featuredInput = form.elements.featured_image;
    const featuredThumb = document.getElementById('postImg');
    const originalFeatured = featuredThumb.getAttribute('src');
    let article, doc, selectedImage, draggedImage, dropTarget, savedRange;
    let dirty = false;
    let pendingImages = 0;

    function markEdited() {
        dirty = true;
        updateNavigation();
    }

    function updateNavigation() {
        const nav = doc.querySelector('.ind-editorial-toc');
        if (!nav) return;
        const label = nav.firstElementChild;
        nav.replaceChildren(label);
        article.querySelectorAll('h1, h2, h3').forEach((heading, index) => {
            const text = heading.textContent.trim();
            if (!text) return;
            if (!heading.id) {
                let id = 'editor-heading-' + (index + 1);
                while (doc.getElementById(id)) id += '-section';
                heading.id = id;
            }
            const link = doc.createElement('a');
            link.href = '#' + heading.id;
            link.dataset.headingLevel = heading.tagName.slice(1);
            link.textContent = text;
            nav.append(link);
        });
        const empty = nav.childElementCount === 1;
        nav.closest('aside').hidden = empty;
        nav.closest('main').classList.toggle('ind-editorial-story--body-only', empty);
    }

    function selectImage(image) {
        selectedImage?.removeAttribute('data-selected');
        selectedImage = image;
        if (image) image.dataset.selected = '';
        imageTools.hidden = !image;
        imageWidth.value = image?.dataset.insightSize || '100';
        imageWidthValue.value = imageWidth.value + '%';
        const current = image?.closest('.ind-editorial-row')?.dataset.imageAlign
            || image?.closest('.ind-placed-image')?.dataset.imageAlign || '';
        imageTools.querySelectorAll('[data-insight-align]').forEach(button => {
            button.setAttribute('aria-pressed', String(button.dataset.insightAlign === current));
        });
    }

    function imageBlock(image) {
        const figure = image.closest('figure');
        if (figure && figure.querySelectorAll('img').length === 1) return figure;
        const paragraph = image.closest('p');
        return paragraph && !paragraph.textContent.trim() && paragraph.querySelectorAll('img').length === 1
            ? paragraph : image;
    }

    function detachImage(image) {
        const block = imageBlock(image);
        const media = image.closest('.ind-editorial-media');
        const wide = image.closest('.ind-editorial-wide');
        block.remove();
        if (media && !media.querySelector('img') && !media.textContent.trim()) {
            const row = media.closest('.ind-editorial-row');
            const prose = row.querySelector('.ind-editorial-text');
            prose.className = 'ind-editorial-prose';
            row.replaceWith(prose);
        }
        if (wide && !wide.querySelector('img') && !wide.textContent.trim()) wide.remove();
        return block;
    }

    function placeImage(block, target, side) {
        let figure = block;
        if (block.tagName !== 'FIGURE') {
            figure = doc.createElement('figure');
            figure.append(block);
        }
        figure.classList.add('ind-placed-image');
        figure.dataset.imageAlign ||= 'center';
        if (target && article.contains(target)) target.insertAdjacentElement(side === 'before' ? 'beforebegin' : 'afterend', figure);
        else article.append(figure);
        const image = figure.querySelector('img');
        image.draggable = true;
        selectImage(image);
        markEdited();
    }

    function paragraphAt(node) {
        if (!node || !article.contains(node)) return null;
        const el = node.nodeType === 1 ? node : node.parentElement;
        const block = el.closest('p, h1, h2, h3, h4, h5, h6, pre, blockquote, ul, ol, table');
        return block && !block.closest('.ind-editorial-media, figure, .ind-editorial-wide') ? block : null;
    }

    function showDrop(target, side) {
        dropTarget?.removeAttribute('data-drop-side');
        dropTarget = target;
        if (target) target.dataset.dropSide = side;
    }

    function addImage(file, target, side) {
        if (!file) return;
        if (!/^image\/(jpeg|png|gif|webp|avif)$/.test(file.type) || file.size > 5 * 1024 * 1024) {
            status.textContent = 'Choose a JPG, PNG, GIF, WebP, or AVIF image up to 5 MB.';
            return;
        }
        status.textContent = '';
        pendingImages++;
        const reader = new FileReader();
        reader.onload = () => {
            const image = doc.createElement('img');
            image.src = reader.result;
            image.alt = '';
            placeImage(image, target, side);
        };
        reader.onerror = () => { status.textContent = 'The image could not be opened.'; };
        reader.onloadend = () => { pendingImages--; };
        reader.readAsDataURL(file);
    }

    function startEditor() {
        doc = frame.contentDocument;
        article = doc?.querySelector('.ind-editorial-content');
        if (!article || article.hasAttribute('data-editing')) return;
        try {
            doc.documentElement.dataset.theme = localStorage.getItem('cwt-theme') === 'dark' ? 'dark' : 'light';
        } catch {}
        article.contentEditable = 'true';
        article.setAttribute('role', 'textbox');
        article.setAttribute('aria-label', 'Article body');
        article.setAttribute('aria-multiline', 'true');
        article.dataset.editing = '';
        article.querySelectorAll('img').forEach(image => { image.draggable = true; });
        article.addEventListener('input', markEdited);
        doc.addEventListener('selectionchange', () => {
            const selection = doc.getSelection();
            if (selection.rangeCount && article.contains(selection.anchorNode) && article.contains(selection.focusNode)) {
                savedRange = selection.getRangeAt(0).cloneRange();
            }
        });
        doc.addEventListener('click', event => {
            const link = event.target.closest('a');
            if (link) {
                event.preventDefault();
                if (link.closest('.ind-editorial-toc')) {
                    const heading = doc.getElementById(link.hash.slice(1));
                    heading?.scrollIntoView({ block: 'start' });
                }
            }
            if (article.contains(event.target)) selectImage(event.target.closest('img'));
        });
        article.addEventListener('paste', event => {
            event.preventDefault();
            const file = event.clipboardData.files[0];
            if (file) addImage(file, paragraphAt(doc.getSelection().anchorNode));
            else doc.execCommand('insertText', false, event.clipboardData.getData('text/plain'));
        });
        article.addEventListener('dragstart', event => {
            draggedImage = event.target.closest('img');
            if (!draggedImage) return;
            event.dataTransfer.setData('text/plain', 'article-image');
            event.dataTransfer.effectAllowed = 'move';
        });
        article.addEventListener('dragend', () => {
            draggedImage = null;
            showDrop(null);
        });
        article.addEventListener('dragover', event => {
            event.preventDefault();
            const target = paragraphAt(event.target);
            const rect = target?.getBoundingClientRect();
            showDrop(target, rect && event.clientY < rect.top + rect.height / 2 ? 'before' : 'after');
            event.dataTransfer.dropEffect = draggedImage ? 'move' : 'copy';
        });
        article.addEventListener('dragleave', event => {
            if (!article.contains(event.relatedTarget)) showDrop(null);
        });
        article.addEventListener('drop', event => {
            event.preventDefault();
            const target = dropTarget;
            const side = target?.dataset.dropSide;
            showDrop(null);
            if (draggedImage) {
                if (!target || !imageBlock(draggedImage).contains(target)) placeImage(detachImage(draggedImage), target, side);
                draggedImage = null;
            } else {
                addImage(event.dataTransfer.files[0], target, side);
            }
        });
        updateNavigation();
    }

    frame.addEventListener('load', startEditor);
    if (frame.contentDocument?.readyState === 'complete') startEditor();

    function format(command, value = null) {
        if (!article) return;
        article.focus();
        if (savedRange && article.contains(savedRange.commonAncestorContainer)) {
            const selection = doc.getSelection();
            selection.removeAllRanges();
            selection.addRange(savedRange);
        }
        if (doc.execCommand(command, false, value)) markEdited();
    }

    document.querySelectorAll('[data-insight-command]').forEach(button => {
        button.addEventListener('mousedown', event => event.preventDefault());
        button.addEventListener('click', () => {
            const command = button.dataset.insightCommand;
            if (command !== 'createLink') { format(command); return; }
            if (!savedRange || savedRange.collapsed) {
                status.textContent = 'Select the text you want to link first.';
                return;
            }
            const url = window.prompt('Link URL');
            if (url && /^https?:\/\//i.test(url.trim())) format(command, url.trim());
        });
    });
    document.getElementById('insightBlockFormat').addEventListener('change', event => format('formatBlock', event.target.value));
    document.getElementById('insightAddImage').addEventListener('click', () => { if (article) fileInput.click(); });
    fileInput.addEventListener('change', () => {
        addImage(fileInput.files[0], paragraphAt(savedRange?.startContainer));
        fileInput.value = '';
    });
    imageTools.querySelectorAll('[data-insight-align]').forEach(button => {
        button.addEventListener('click', () => {
            if (!selectedImage) return;
            const alignment = button.dataset.insightAlign;
            const row = selectedImage.closest('.ind-editorial-media')?.closest('.ind-editorial-row');
            if (row) row.dataset.imageAlign = alignment;
            else {
                let block = imageBlock(selectedImage);
                const paragraph = block === selectedImage ? paragraphAt(selectedImage) : null;
                if (paragraph) {
                    placeImage(detachImage(selectedImage), paragraph, 'before');
                    block = imageBlock(selectedImage);
                }
                if (block.tagName !== 'FIGURE') {
                    const figure = doc.createElement('figure');
                    block.replaceWith(figure);
                    figure.append(block);
                    block = figure;
                }
                block.classList.add('ind-placed-image');
                block.dataset.imageAlign = alignment;
            }
            selectImage(selectedImage);
            markEdited();
        });
    });
    imageWidth.addEventListener('input', () => {
        if (!selectedImage) return;
        selectedImage.dataset.insightSize = imageWidth.value;
        selectedImage.style.maxWidth = imageWidth.value + '%';
        selectedImage.style.height = 'auto';
        imageWidthValue.value = selectedImage.style.maxWidth;
        markEdited();
    });

    const cropDialog = document.getElementById('insightCropDialog');
    const cropCanvas = document.getElementById('insightCropCanvas');
    const cropStatus = document.getElementById('insightCropStatus');
    const applyCrop = document.getElementById('insightApplyCrop');
    const cropInputs = Object.fromEntries([...cropDialog.querySelectorAll('[data-crop]')]
        .map(input => [input.dataset.crop, input]));
    let cropSource, cropTarget, cropStart;

    function cropBounds() {
        const x = Math.min(99, Math.max(0, Number(cropInputs.x.value) || 0));
        const y = Math.min(99, Math.max(0, Number(cropInputs.y.value) || 0));
        return {
            x, y,
            width: Math.min(100 - x, Math.max(1, Number(cropInputs.width.value) || 1)),
            height: Math.min(100 - y, Math.max(1, Number(cropInputs.height.value) || 1)),
        };
    }

    function drawCrop() {
        if (!cropSource?.naturalWidth || cropCanvas.hidden) return;
        const box = cropBounds();
        const ratioX = cropCanvas.width / 100;
        const ratioY = cropCanvas.height / 100;
        const x = box.x * ratioX;
        const y = box.y * ratioY;
        const width = box.width * ratioX;
        const height = box.height * ratioY;
        const ctx = cropCanvas.getContext('2d');
        ctx.clearRect(0, 0, cropCanvas.width, cropCanvas.height);
        ctx.drawImage(cropSource, 0, 0, cropCanvas.width, cropCanvas.height);
        ctx.fillStyle = '#091627b3';
        ctx.beginPath();
        ctx.rect(0, 0, cropCanvas.width, cropCanvas.height);
        ctx.rect(x, y, width, height);
        ctx.fill('evenodd');
        ctx.strokeStyle = '#fff';
        ctx.lineWidth = 2;
        ctx.strokeRect(x + 1, y + 1, Math.max(0, width - 2), Math.max(0, height - 2));
    }

    Object.values(cropInputs).forEach(input => {
        input.addEventListener('input', drawCrop);
        input.addEventListener('change', () => {
            const bounds = cropBounds();
            Object.keys(bounds).forEach(key => { cropInputs[key].value = bounds[key]; });
            drawCrop();
        });
    });

    document.getElementById('insightCropImage').addEventListener('click', () => {
        if (!selectedImage) return;
        cropTarget = selectedImage;
        const source = new Image();
        cropSource = source;
        const url = new URL(cropTarget.currentSrc || cropTarget.src, doc.baseURI);
        if (/^https?:$/.test(url.protocol) && url.origin !== location.origin) source.crossOrigin = 'anonymous';
        cropInputs.x.value = cropInputs.y.value = 0;
        cropInputs.width.value = cropInputs.height.value = 100;
        cropCanvas.hidden = true;
        applyCrop.disabled = true;
        cropStatus.textContent = 'Loading image…';
        cropDialog.showModal();
        source.onload = () => {
            if (cropSource !== source || !cropDialog.open) return;
            const scale = Math.min(1, 650 / source.naturalWidth, 400 / source.naturalHeight);
            cropCanvas.width = Math.max(1, Math.round(source.naturalWidth * scale));
            cropCanvas.height = Math.max(1, Math.round(source.naturalHeight * scale));
            cropCanvas.hidden = false;
            applyCrop.disabled = false;
            cropStatus.textContent = '';
            drawCrop();
        };
        source.onerror = () => {
            if (cropSource === source && cropDialog.open) {
                cropStatus.textContent = 'Couldn’t open this image for cropping. If it’s hosted elsewhere, add a local copy first.';
            }
        };
        source.src = url.href;
    });

    function cropPoint(event) {
        const rect = cropCanvas.getBoundingClientRect();
        return {
            x: Math.min(100, Math.max(0, 100 * (event.clientX - rect.left) / rect.width)),
            y: Math.min(100, Math.max(0, 100 * (event.clientY - rect.top) / rect.height)),
        };
    }

    cropCanvas.addEventListener('pointerdown', event => {
        if (event.button !== 0) return;
        cropStart = cropPoint(event);
        cropCanvas.setPointerCapture(event.pointerId);
    });
    cropCanvas.addEventListener('pointermove', event => {
        if (!cropStart) return;
        const point = cropPoint(event);
        cropInputs.x.value = Math.floor(Math.min(cropStart.x, point.x));
        cropInputs.y.value = Math.floor(Math.min(cropStart.y, point.y));
        cropInputs.width.value = Math.max(1, Math.round(Math.abs(cropStart.x - point.x)));
        cropInputs.height.value = Math.max(1, Math.round(Math.abs(cropStart.y - point.y)));
        drawCrop();
    });
    cropCanvas.addEventListener('lostpointercapture', () => { cropStart = null; });
    cropDialog.addEventListener('close', () => {
        if (!cropDialog.open) cropSource = cropTarget = cropStart = null;
    });

    applyCrop.addEventListener('click', () => {
        if (!cropSource?.naturalWidth || !cropTarget || !article.contains(cropTarget)) return;
        const bounds = cropBounds();
        const width = cropSource.naturalWidth * bounds.width / 100;
        const height = cropSource.naturalHeight * bounds.height / 100;
        const scale = Math.min(1, 2400 / Math.max(width, height));
        const output = document.createElement('canvas');
        output.width = Math.max(1, Math.round(width * scale));
        output.height = Math.max(1, Math.round(height * scale));
        try {
            output.getContext('2d').drawImage(cropSource,
                cropSource.naturalWidth * bounds.x / 100, cropSource.naturalHeight * bounds.y / 100,
                width, height, 0, 0, output.width, output.height);
            const cropped = output.toDataURL('image/webp', 0.92);
            if (!cropped.startsWith('data:image/') || cropped.length > 4 * Math.ceil(5 * 1024 * 1024 / 3)) {
                cropStatus.textContent = 'The crop is too large to save. Select a smaller area.';
                return;
            }

            // Cropping the article copy must not alter the separately stored featured image.
            cropTarget.removeAttribute('data-insight-featured');
            cropTarget.removeAttribute('srcset');
            cropTarget.removeAttribute('sizes');
            cropTarget.removeAttribute('width');
            cropTarget.removeAttribute('height');
            cropTarget.closest('picture')?.querySelectorAll('source').forEach(source => source.remove());
            cropTarget.src = cropped;
            markEdited();
            cropDialog.close();
        } catch {
            cropStatus.textContent = 'Couldn’t crop this image. Try adding a local copy.';
        }
    });

    document.getElementById('insightRemoveImage').addEventListener('click', () => {
        if (!selectedImage) return;
        detachImage(selectedImage);
        selectImage(null);
        markEdited();
    });
    let coverObjectUrl;
    featuredInput.addEventListener('change', () => {
        if (coverObjectUrl) URL.revokeObjectURL(coverObjectUrl);
        coverObjectUrl = featuredInput.files[0] ? URL.createObjectURL(featuredInput.files[0]) : null;
        const source = coverObjectUrl || originalFeatured;
        featuredThumb.src = source;
        featuredThumb.style.display = source ? 'block' : 'none';
        article?.querySelectorAll('[data-insight-featured]').forEach(image => { image.src = source; });
    });

    function serializeArticle() {
        const copy = article.cloneNode(true);
        copy.querySelectorAll('[data-selected], [data-drop-side], [draggable]').forEach(element => {
            element.removeAttribute('data-selected');
            element.removeAttribute('data-drop-side');
            element.removeAttribute('draggable');
        });
        copy.querySelectorAll('[data-insight-featured]').forEach(image => image.removeAttribute('src'));
        return '<div data-insight-layout="1">' + copy.innerHTML + '</div>';
    }

    var tags = [];
    if (window.INITIAL_HASHTAGS) {
        tags = window.INITIAL_HASHTAGS.split(',').map(function (t) { return t.trim(); }).filter(Boolean);
    }

    function renderTags() {
        tagContainer.innerHTML = '';
        tags.forEach(function (tag, idx) {
            var pill = document.createElement('span');
            pill.className = 'tag-pill';
            var text = document.createTextNode(tag + ' ');
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.setAttribute('aria-label', 'Remove ' + tag);
            btn.innerHTML = '&times;';
            btn.addEventListener('click', function () { tags.splice(idx, 1); sync(); });
            pill.appendChild(text);
            pill.appendChild(btn);
            tagContainer.appendChild(pill);
        });
    }

    function sync() {
        hiddenTags.value = tags.join(',');
        renderTags();
    }

    function addTag(value) {
        value = (value || '').trim().replace(/^#/, '');
        if (!value) return;
        var formatted = value.indexOf('#') === 0 ? value : '#' + value;
        formatted = '#' + value.replace(/^#+/, '');
        if (tags.indexOf(formatted) === -1) {
            tags.push(formatted);
            sync();
        }
    }

    tagInput.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' || e.key === ',') {
            e.preventDefault();
            addTag(tagInput.value);
            tagInput.value = '';
        } else if (e.key === 'Backspace' && tagInput.value === '' && tags.length > 0) {
            tags.pop();
            sync();
        }
    });

    tagInput.addEventListener('blur', function () {
        if (tagInput.value.trim() !== '') {
            addTag(tagInput.value);
            tagInput.value = '';
        }
    });

    form.addEventListener('submit', event => {
        if (pendingImages) {
            event.preventDefault();
            status.textContent = 'Wait for the image to finish loading before saving.';
            return;
        }
        if (tagInput.value.trim()) addTag(tagInput.value);
        if (tags.length < 2) {
            event.preventDefault();
            Swal.fire(Object.assign({}, window.SwalDefaults, {
                icon: 'warning', title: 'At least 2 hashtags required',
                text: 'Please add a minimum of 2 hashtags before saving.'
            }));
            return;
        }
        if (dirty) hiddenInput.value = serializeArticle();
    });

    var topicInput = document.getElementById('insight_topic');
    var slugInput = document.getElementById('insight_slug');
    if (topicInput && slugInput) {
        topicInput.addEventListener('blur', function () {
            if (slugInput.value.trim() === '' && topicInput.value.trim() !== '') {
                slugInput.value = topicInput.value.toLowerCase()
                    .replace(/[^a-z0-9\s-]/g, '').replace(/[\s-]+/g, '-').replace(/^-|-$/g, '');
            }
        });
    }

    sync();
});