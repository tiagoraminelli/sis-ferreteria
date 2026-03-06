// ================= MODAL =================

function openModal() {
    document.getElementById('productModal').classList.remove('hidden')
}

function closeModal() {
    document.getElementById('productModal').classList.add('hidden')
}

// ================= EDITAR =================

function editProduct(product) {

    openModal()

    document.getElementById('prodId').value = product.id
    document.getElementById('prodNombre').value = product.nombre
    document.getElementById('prodPrecio').value = product.precio

}

// ================= ELIMINAR =================

function confirmDelete(id) {

    if(!confirm("¿Eliminar producto?")) return

    const form = document.createElement("form")

    form.method = "POST"

    form.innerHTML = `
        <input type="hidden" name="delete_product" value="1">
        <input type="hidden" name="id" value="${id}">
    `

    document.body.appendChild(form)

    form.submit()

}