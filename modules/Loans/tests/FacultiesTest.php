<?php

namespace Modules\Loans\Tests;

use Modules\Loans\Actions\DeleteContact;
use Modules\Loans\Models\Contact;
use Modules\Loans\Models\Council;
use Modules\Loans\Models\Faculty;

/**
 * Councils ("Fachschaftsräte") and their faculties ("Fachschaften"), kept with the contacts.
 */
class FacultiesTest extends LoansTestCase
{
    public function test_faculties_are_kept_with_the_contact_settings(): void
    {
        $admin = $this->admin();
        $council = Council::firstWhere('number', 5);

        $this->actingAs($admin)->get('/loans/contacts/settings')->assertOk()
            ->assertInertia(fn ($page) => $page->component('Loans::Contacts/Settings', false)->has('councils', 10)->has('faculties', 0));
        $this->actingAs($admin)->post('/loans/faculties', ['name' => 'Elektrotechnik', 'council_id' => $council->id])->assertSessionHasNoErrors();
        $faculty = Faculty::where('name', 'Elektrotechnik')->firstOrFail();
        $this->assertSame('Elektrotechnik (FSR 5)', $faculty->label());

        // the contact form gets the faculties with their council
        $this->assertSame([['value' => $faculty->id, 'label' => 'Elektrotechnik']], collect(Council::options())->firstWhere('value', $council->id)['faculties']);

        $this->actingAs($admin)->put("/loans/faculties/{$faculty->id}", ['name' => 'Elektrotechnik', 'council_id' => $council->id, 'is_active' => false]);
        $this->assertSame([], collect(Council::options())->firstWhere('value', $council->id)['faculties']);
        $this->assertSame([], Faculty::options());

        $this->actingAs($this->userWithPermissions('loans.view', 'loans.manage'))->post('/loans/faculties', ['name' => 'X', 'council_id' => $council->id])->assertForbidden();
        $this->actingAs($this->userWithPermissions('loans.view', 'loans.manage'))->get('/loans/contacts/settings')->assertForbidden();
    }

    public function test_a_contact_with_a_faculty_belongs_to_its_council(): void
    {
        $user = $this->userWithPermissions('loans.view', 'loans.manage');
        $faculty = Faculty::create(['name' => 'Informatik', 'council_id' => Council::firstWhere('number', 5)->id]);

        // a council that does not fit the faculty is overwritten
        $this->actingAs($user)->postJson('/loans/contacts', ['name' => 'Max Muster', 'faculty_id' => $faculty->id, 'council_id' => Council::firstWhere('number', 1)->id])
            ->assertCreated()->assertJsonPath('affiliation', 'Informatik (FSR 5)');
        $contact = Contact::firstWhere('name', 'Max Muster');
        $this->assertSame($faculty->council_id, $contact->council_id);

        // moving the faculty to another council moves its contacts along
        $other = Council::firstWhere('number', 6);
        $this->actingAs($this->admin())->put("/loans/faculties/{$faculty->id}", ['name' => 'Informatik', 'council_id' => $other->id, 'is_active' => true]);
        $this->assertSame($other->id, $contact->fresh()->council_id);

        // without faculty the council stays as chosen
        $this->actingAs($user)->putJson("/loans/contacts/{$contact->id}", ['name' => 'Max Muster', 'faculty_id' => null, 'council_id' => $other->id])
            ->assertOk()->assertJsonPath('affiliation', 'FSR 6');
    }

    public function test_councils_and_faculties_with_contacts_are_not_deleted(): void
    {
        $admin = $this->admin();
        $council = Council::firstWhere('number', 5);
        $faculty = Faculty::create(['name' => 'Informatik', 'council_id' => $council->id]);
        $this->contact(['faculty_id' => $faculty->id]);

        $this->actingAs($admin)->delete("/loans/faculties/{$faculty->id}")->assertSessionHasErrors('faculty');
        $this->actingAs($admin)->delete("/loans/councils/{$council->id}")->assertSessionHasErrors('council');

        // a council with a faculty but no contacts is not deleted either
        $empty = Council::firstWhere('number', 9);
        $unused = Faculty::create(['name' => 'Chemie', 'council_id' => $empty->id]);
        $this->actingAs($admin)->delete("/loans/councils/{$empty->id}")->assertSessionHasErrors('council');
        $this->actingAs($admin)->delete("/loans/faculties/{$unused->id}")->assertRedirect();
        $this->assertModelMissing($unused);
        $this->actingAs($admin)->delete("/loans/councils/{$empty->id}")->assertRedirect();
        $this->assertModelMissing($empty);
    }

    public function test_a_deleted_contact_keeps_its_council_beside_the_name(): void
    {
        $faculty = Faculty::create(['name' => 'Informatik', 'council_id' => Council::firstWhere('number', 5)->id]);
        $contact = $this->contact(['faculty_id' => $faculty->id]);

        $this->assertSame('Informatik (FSR 5)', $contact->fresh()->affiliation());
        $this->assertSame('Erika Muster (FSR 5)', DeleteContact::keptName($contact->fresh()));
    }
}
