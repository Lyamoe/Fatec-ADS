const appElement = document.getElementById("new-stock-app");

const existingFlavors = appElement?.dataset.flavors
	? JSON.parse(appElement.dataset.flavors)
	: [];

const existingContainers = appElement?.dataset.containers
	? JSON.parse(appElement.dataset.containers)
	: [];

let stagedItems = [];
let editingIndex = null;

const form = document.getElementById("stock-entry-form");
const feedbackBox = document.getElementById("feedback-box");

const flavorInput = document.getElementById("flavour-search");
const flavorIdInput = document.getElementById("flavor-id");
const isNewFlavorInput = document.getElementById("is-new-flavor");
const flavorDropdown = document.getElementById("flavour-dropdown");

const containerInput = document.getElementById("container-search");
const containerIdInput = document.getElementById("container-id");
const isNewContainerInput = document.getElementById("is-new-container");
const containerDropdown = document.getElementById("container-dropdown");
const containerCodeGroup = document.getElementById("new-container-code-group");
const containerCodeInput = document.getElementById("container-code");
const containerWeightInput = document.getElementById("container-weight");

const arrivalDateInput = document.getElementById("arrival-date");
const bestBeforeInput = document.getElementById("best-before-date");
const grossWeightInput = document.getElementById("gross-weight");
const netWeightInput = document.getElementById("net-weight");

const btnAddItem = document.getElementById("btn-add-item");
const btnCancelEdit = document.getElementById("btn-cancel-edit");
const stagingSection = document.getElementById("staging-section");
const stagingCount = document.getElementById("staging-count");
const stagingTbody = document.getElementById("staging-tbody");
const btnSaveAll = document.getElementById("btn-save-all");

function normalizeText(str) {
	return str
		.toLowerCase()
		.normalize("NFD")
		.replace(/[\u0300-\u036f]/g, "")
		.trim();
}

function escapeHtml(str) {
	const div = document.createElement("div");
	div.textContent = str;
	return div.innerHTML;
}

function showFeedback(message, type = "error") {
	feedbackBox.textContent = message;
	feedbackBox.className = `feedback-msg feedback-msg--${type}`;
}

function clearFeedback() {
	feedbackBox.textContent = "";
	feedbackBox.className = "feedback-msg is-hidden";
}

function addDaysToDate(dateStr, days) {
	if (!dateStr) return "";
	const [year, month, day] = dateStr.split("-").map(Number);
	const date = new Date(Date.UTC(year, month - 1, day));
	date.setUTCDate(date.getUTCDate() + days);
	return date.toISOString().split("T")[0];
}

function formatDateBR(dateStr) {
	if (!dateStr) return "";
	const [y, m, d] = dateStr.split("-");
	return `${d}/${m}/${y}`;
}

function updateBestBefore() {
	bestBeforeInput.value = addDaysToDate(arrivalDateInput.value, 30);
}

function updateNetWeight() {
	const gross = parseInt(grossWeightInput.value, 10);
	const tare = parseInt(containerWeightInput.value, 10);
	if (!isNaN(gross) && !isNaN(tare)) {
		netWeightInput.value = gross - tare;
	} else {
		netWeightInput.value = "";
	}
}

function setupSearchableSelect({
	inputEl,
	dropdownEl,
	getItems,
	createLabelPrefix,
	formatOptionLabel,
	onSelectExisting,
	onSelectNew,
	onClearSelection,
}) {
	function renderOptions() {
		const rawQuery = inputEl.value.trim();
		const normQuery = normalizeText(rawQuery);
		const items = getItems();

		const matches = items.filter((item) =>
			normalizeText(formatOptionLabel(item)).includes(normQuery),
		);

		dropdownEl.innerHTML = "";

		matches.forEach((item) => {
			const li = document.createElement("li");
			li.className = "searchable-select__option";
			li.textContent = formatOptionLabel(item);
			li.addEventListener("mousedown", (e) => {
				e.preventDefault();
				inputEl.value = item.name;
				dropdownEl.classList.remove("is-open");
				onSelectExisting(item);
			});
			dropdownEl.appendChild(li);
		});

		const exactMatch = items.some(
			(item) => normalizeText(item.name) === normQuery,
		);
		if (rawQuery.length > 0 && !exactMatch) {
			const createLi = document.createElement("li");
			createLi.className =
				"searchable-select__option searchable-select__option--create";
			createLi.innerHTML = `<i class="fa-solid fa-plus"></i> ${escapeHtml(createLabelPrefix)}: "${escapeHtml(rawQuery)}"`;
			createLi.addEventListener("mousedown", (e) => {
				e.preventDefault();
				inputEl.value = rawQuery;
				dropdownEl.classList.remove("is-open");
				onSelectNew(rawQuery);
			});
			dropdownEl.appendChild(createLi);
		}

		if (dropdownEl.children.length > 0) {
			dropdownEl.classList.add("is-open");
		} else {
			dropdownEl.classList.remove("is-open");
		}
	}

	inputEl.addEventListener("focus", renderOptions);

	inputEl.addEventListener("input", () => {
		onClearSelection();
		renderOptions();
	});

	inputEl.addEventListener("blur", () => {
		const rawQuery = inputEl.value.trim();
		const normQuery = normalizeText(rawQuery);
		const items = getItems();
		const exactItem = items.find(
			(item) => normalizeText(item.name) === normQuery,
		);

		if (exactItem) {
			inputEl.value = exactItem.name;
			onSelectExisting(exactItem);
		} else if (rawQuery.length > 0) {
			onSelectNew(rawQuery);
		}
		dropdownEl.classList.remove("is-open");
	});
}

function getAllAvailableFlavors() {
	const map = new Map();
	existingFlavors.forEach((f) => map.set(normalizeText(f.name), f));
	stagedItems.forEach((item) => {
		if (item.is_new_flavor && !map.has(normalizeText(item.flavor_name))) {
			map.set(normalizeText(item.flavor_name), {
				id: null,
				name: item.flavor_name,
				isStagedNew: true,
			});
		}
	});
	return Array.from(map.values());
}

function getAllAvailableContainers() {
	const map = new Map();
	existingContainers.forEach((c) => map.set(normalizeText(c.name), c));
	stagedItems.forEach((item) => {
		if (item.is_new_container && !map.has(normalizeText(item.container_name))) {
			map.set(normalizeText(item.container_name), {
				id: null,
				name: item.container_name,
				code: item.container_code,
				weight: item.tare_weight_grams,
				isStagedNew: true,
			});
		}
	});
	return Array.from(map.values());
}

setupSearchableSelect({
	inputEl: flavorInput,
	dropdownEl: flavorDropdown,
	getItems: getAllAvailableFlavors,
	createLabelPrefix: "Adicionar novo sabor",
	formatOptionLabel: (item) =>
		item.isStagedNew ? `${item.name} (novo no lote)` : item.name,
	onSelectExisting: (item) => {
		flavorIdInput.value = item.id ?? "";
		isNewFlavorInput.value = item.id ? "0" : "1";
	},
	onSelectNew: () => {
		flavorIdInput.value = "";
		isNewFlavorInput.value = "1";
	},
	onClearSelection: () => {
		flavorIdInput.value = "";
		isNewFlavorInput.value = "0";
	},
});

setupSearchableSelect({
	inputEl: containerInput,
	dropdownEl: containerDropdown,
	getItems: getAllAvailableContainers,
	createLabelPrefix: "Adicionar novo recipiente",
	formatOptionLabel: (item) => {
		const codePart = item.code ? ` [${item.code}]` : "";
		return `${item.name}${codePart} (${item.weight}g)`;
	},
	onSelectExisting: (item) => {
		containerIdInput.value = item.id ?? "";
		isNewContainerInput.value = item.id ? "0" : "1";
		containerWeightInput.value = item.weight;
		containerWeightInput.readOnly = true;
		containerCodeGroup.classList.add("is-hidden");
		containerCodeInput.required = false;
		containerCodeInput.value = item.code || "";
		updateNetWeight();
	},
	onSelectNew: () => {
		containerIdInput.value = "";
		isNewContainerInput.value = "1";
		containerWeightInput.readOnly = false;
		if (!containerWeightInput.value) {
			containerWeightInput.placeholder = "Informe a tara em gramas";
		}
		containerCodeGroup.classList.remove("is-hidden");
		containerCodeInput.required = true;
		updateNetWeight();
	},
	onClearSelection: () => {
		containerIdInput.value = "";
		isNewContainerInput.value = "0";
		containerWeightInput.value = "";
		containerWeightInput.readOnly = true;
		containerCodeGroup.classList.add("is-hidden");
		containerCodeInput.required = false;
		containerCodeInput.value = "";
		updateNetWeight();
	},
});

arrivalDateInput.addEventListener("change", updateBestBefore);
grossWeightInput.addEventListener("input", updateNetWeight);
containerWeightInput.addEventListener("input", updateNetWeight);

function resetFormFields() {
	const currentArrival = arrivalDateInput.value || arrivalDateInput.defaultValue;
	form.reset();
	arrivalDateInput.value = currentArrival;
	updateBestBefore();

	flavorIdInput.value = "";
	isNewFlavorInput.value = "0";
	containerIdInput.value = "";
	isNewContainerInput.value = "0";
	containerWeightInput.readOnly = true;
	containerWeightInput.placeholder =
		"Selecione um recipiente ou informe o peso";
	containerCodeGroup.classList.add("is-hidden");
	containerCodeInput.required = false;
	netWeightInput.value = "";

	editingIndex = null;
	btnAddItem.textContent = "Adicionar gelato";
	btnCancelEdit.classList.add("is-hidden");
}

form.addEventListener("submit", (e) => {
	e.preventDefault();
	clearFeedback();

	const flavorName = flavorInput.value.trim();
	const flavorId = flavorIdInput.value
		? parseInt(flavorIdInput.value, 10)
		: null;
	const isNewFlavor = !flavorId;

	const containerName = containerInput.value.trim();
	const containerId = containerIdInput.value
		? parseInt(containerIdInput.value, 10)
		: null;
	const isNewContainer = !containerId;
	const containerCode = containerCodeInput.value.trim();

	const tareWeight = parseInt(containerWeightInput.value, 10);
	const grossWeight = parseInt(grossWeightInput.value, 10);
	const arrivalDate = arrivalDateInput.value;
	const bestBeforeDate = addDaysToDate(arrivalDate, 30);

	if (!flavorName) {
		showFeedback("Por favor, selecione ou digite um sabor.");
		flavorInput.focus();
		return;
	}
	if (!containerName) {
		showFeedback("Por favor, selecione ou digite um recipiente.");
		containerInput.focus();
		return;
	}
	if (isNewContainer && !containerCode) {
		showFeedback("Informe o código do novo recipiente.");
		containerCodeInput.focus();
		return;
	}
	if (isNaN(tareWeight) || tareWeight <= 0) {
		showFeedback(
			"Informe um peso válido (tara) maior que zero para o recipiente.",
		);
		containerWeightInput.focus();
		return;
	}
	if (isNaN(grossWeight) || grossWeight <= tareWeight) {
		showFeedback(
			`O peso bruto deve ser maior que o peso do recipiente (${tareWeight}g).`,
		);
		grossWeightInput.focus();
		return;
	}
	if (!arrivalDate) {
		showFeedback("Informe a data de chegada.");
		arrivalDateInput.focus();
		return;
	}

	const entry = {
		flavor_id: flavorId,
		flavor_name: flavorName,
		is_new_flavor: isNewFlavor,
		container_id: containerId,
		container_name: containerName,
		container_code: isNewContainer ? containerCode : "",
		is_new_container: isNewContainer,
		tare_weight_grams: tareWeight,
		gross_weight_grams: grossWeight,
		net_weight_grams: grossWeight - tareWeight,
		arrival_date: arrivalDate,
		best_before_date: bestBeforeDate,
	};

	if (editingIndex !== null) {
		stagedItems[editingIndex] = entry;
	} else {
		stagedItems.push(entry);
	}

	renderStagingTable();
	resetFormFields();
});

btnCancelEdit.addEventListener("click", () => {
	clearFeedback();
	resetFormFields();
});

function renderStagingTable() {
	stagingCount.textContent = stagedItems.length;

	if (stagedItems.length === 0) {
		stagingSection.classList.add("is-hidden");
		stagingTbody.innerHTML = "";
		return;
	}

	stagingSection.classList.remove("is-hidden");
	stagingTbody.innerHTML = stagedItems
		.map(
			(item, idx) => `
                <tr>
                    <td>
                        ${escapeHtml(item.flavor_name)}
                        ${item.is_new_flavor ? '<span class="badge-new">Novo</span>' : ""}
                    </td>
                    <td>
                        ${escapeHtml(item.container_name)}
                        ${item.is_new_container ? '<span class="badge-new">Novo</span>' : ""}
                    </td>
                    <td>${item.tare_weight_grams} g</td>
                    <td>${item.gross_weight_grams} g</td>
                    <td><strong>${item.net_weight_grams} g</strong></td>
                    <td>${formatDateBR(item.arrival_date)}</td>
                    <td>${formatDateBR(item.best_before_date)}</td>
                    <td>
                        <button type="button" onclick="editStagedItem(${idx})" title="Editar">
                            <i class="fa-solid fa-pen"></i>
                        </button>
                        <button type="button" onclick="deleteStagedItem(${idx})" title="Excluir">
                            <i class="fa-solid fa-trash"></i>
                        </button>
                    </td>
                </tr>
            `,
		)
		.join("");
}

window.editStagedItem = function (index) {
	const item = stagedItems[index];
	if (!item) return;

	clearFeedback();
	editingIndex = index;

	flavorInput.value = item.flavor_name;
	flavorIdInput.value = item.flavor_id ?? "";
	isNewFlavorInput.value = item.is_new_flavor ? "1" : "0";

	containerInput.value = item.container_name;
	containerIdInput.value = item.container_id ?? "";
	isNewContainerInput.value = item.is_new_container ? "1" : "0";
	containerWeightInput.value = item.tare_weight_grams;

	if (item.is_new_container) {
		containerWeightInput.readOnly = false;
		containerCodeGroup.classList.remove("is-hidden");
		containerCodeInput.required = true;
		containerCodeInput.value = item.container_code || "";
	} else {
		containerWeightInput.readOnly = true;
		containerCodeGroup.classList.add("is-hidden");
		containerCodeInput.required = false;
		containerCodeInput.value = "";
	}

	arrivalDateInput.value = item.arrival_date;
	updateBestBefore();
	grossWeightInput.value = item.gross_weight_grams;
	updateNetWeight();

	btnAddItem.textContent = "Atualizar item";
	btnCancelEdit.classList.remove("is-hidden");
	form.scrollIntoView({ behavior: "smooth" });
};

window.deleteStagedItem = function (index) {
	if (editingIndex === index) {
		resetFormFields();
	} else if (editingIndex !== null && index < editingIndex) {
		editingIndex--;
	}
	stagedItems.splice(index, 1);
	renderStagingTable();
};

btnSaveAll.addEventListener("click", async () => {
	clearFeedback();

	if (stagedItems.length === 0) {
		showFeedback("Adicione pelo menos um gelato à tabela antes de salvar.");
		return;
	}

	btnSaveAll.disabled = true;
	btnSaveAll.textContent = "Salvando...";

	try {
		const response = await fetch(window.location.href, {
			method: "POST",
			headers: {
				"Content-Type": "application/json",
				Accept: "application/json",
			},
			body: JSON.stringify({ items: stagedItems }),
		});

		const result = await response.json();

		if (!response.ok || !result.success) {
			throw new Error(result.message || "Erro ao salvar os dados.");
		}

		stagedItems = [];
		renderStagingTable();
		showFeedback(result.message, "success");
		setTimeout(() => window.location.reload(), 1200);
	} catch (err) {
		showFeedback(err.message, "error");
		btnSaveAll.disabled = false;
		btnSaveAll.textContent = "Salvar informações";
	}
});

window.addEventListener("beforeunload", (e) => {
	if (stagedItems.length > 0) {
		e.preventDefault();
		e.returnValue = "";
	}
});
